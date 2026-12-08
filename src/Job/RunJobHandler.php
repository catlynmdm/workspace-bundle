<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job;

use Catlyn\Model\DataObject;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

#[AsMessageHandler]
class RunJobHandler
{
    public function __construct(
        private JobRepository $jobs,
        private JobService $service,
        private SchemaProvider $schemas,
        private LoggerInterface $logger,
        private TokenStorageInterface $tokens,
    ) {
    }

    public function __invoke(RunJobMessage $message): void
    {
        $job = $this->jobs->find($message->jobId);
        if (!$job || $job['status'] !== JobRepository::QUEUED) {
            return;
        }
        $this->jobs->start($job['id']);

        $user = User::getById($job['userId']);
        $className = $job['payload']['className'] ?? null;
        // jobs on assets have no class
        $schema = $className === null ? [] : $this->schemas->getByName((string) $className);
        if (!$user || $schema === null) {
            $this->jobs->finish($job['id'], JobRepository::FAILED, ['message' => 'User or class no longer exists.', 'errors' => []]);

            return;
        }

        $ctx = new JobContext($job, $user, $schema, $this->jobs);
        // Pimcore reads layout and language rights from the logged-in user; in a worker that is the job owner
        $previousToken = $this->tokens->getToken();
        $securityUser = new SecurityUser($user);
        $this->tokens->setToken(new UsernamePasswordToken($securityUser, 'catlyn_admin', $securityUser->getRoles()));
        $hide = DataObject::getHideUnpublished();
        DataObject::setHideUnpublished(false);
        try {
            $this->service->type($job['type'])->run($ctx);
            $ctx->flush(true);
            if ($this->jobs->status($job['id']) !== JobRepository::CANCELLED) {
                $this->jobs->finish($job['id'], JobRepository::DONE, $ctx->result() + ['errors' => $ctx->errors()]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Workspace job {id} failed: {message}', ['id' => $job['id'], 'message' => $e->getMessage(), 'exception' => $e]);
            $ctx->flush(true);
            $this->jobs->finish($job['id'], JobRepository::FAILED, ['message' => $e->getMessage(), 'errors' => $ctx->errors()]);
        } finally {
            DataObject::setHideUnpublished($hide);
            $this->tokens->setToken($previousToken);
        }
    }
}
