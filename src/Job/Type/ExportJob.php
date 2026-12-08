<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job\Type;

use Catlyn\Model\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\Filesystem\Filesystem;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Job\JobContext;
use Vezo\CatlynWorkspaceBundle\Job\JobTypeInterface;
use Vezo\CatlynWorkspaceBundle\Query\ListingRequest;
use Vezo\CatlynWorkspaceBundle\Query\ProductSearchInterface;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Exports the selected objects with the columns of the current view, read the
 * same way as the grid (query views, no full objects), so it stays fast.
 */
class ExportJob implements JobTypeInterface
{
    private const PAGE = 500;
    private const KEEP_DAYS = 7;

    public function __construct(
        private ProductSearchInterface $search,
        private ClassConfigProvider $configs,
        private string $exportDir,
    ) {
    }

    public function name(): string
    {
        return 'export';
    }

    public function permission(): string
    {
        return Permissions::EXPORT;
    }

    /** Options: {format: csv|xlsx, fields: string[]}. */
    public function validate(array $schema, array $options, User $user): array
    {
        $known = $schema['fields'] + $schema['systemFields'];
        $fields = array_values(array_filter(
            array_map('strval', (array) ($options['fields'] ?? [])),
            static fn ($f) => !empty($known[$f]['capabilities']['grid'])
        ));
        if (!$fields) {
            throw new \InvalidArgumentException('Pick at least one column.');
        }

        return ['format' => ($options['format'] ?? 'csv') === 'xlsx' ? 'xlsx' : 'csv', 'fields' => $fields];
    }

    public function run(JobContext $ctx): void
    {
        $this->cleanup();
        $options = $ctx->options();
        $known = $ctx->schema['fields'] + $ctx->schema['systemFields'];
        $config = $this->configs->get($ctx->schema);
        // the id column always comes first so a file can be matched back to the objects
        $fields = array_values(array_unique(['@id', ...$options['fields']]));

        $rows = [array_map(static fn ($f) => $known[$f]['title'] ?? $f, $fields)];
        // option values are stored as keys; files should show the labels
        $labels = [];
        foreach ($fields as $f) {
            foreach ($known[$f]['config']['options'] ?? [] as $o) {
                $labels[$f][$o['value']] = $o['label'];
            }
        }
        foreach (array_chunk($ctx->ids(), self::PAGE) as $chunk) {
            if ($ctx->cancelled()) {
                return;
            }
            $request = new ListingRequest(
                pageSize: count($chunk),
                locale: $ctx->job['payload']['locale'] ?? null,
                fields: $fields,
                channel: $ctx->job['payload']['channel'] ?? null,
                ids: $chunk,
            );
            $byId = [];
            foreach ($this->search->search($ctx->schema, $config, $request)['items'] as $item) {
                $byId[$item['id']] = $item;
            }
            foreach ($chunk as $id) {
                if (!isset($byId[$id])) {
                    $ctx->fail($id, 'Object no longer exists.');
                    continue;
                }
                $rows[] = array_map(function ($f) use ($byId, $id, $labels) {
                    $value = $byId[$id]['values'][$f] ?? null;
                    if (isset($labels[$f])) {
                        $value = is_array($value) ? array_map(static fn ($v) => $labels[$f][$v] ?? $v, $value) : ($labels[$f][$value] ?? $value);
                    }

                    return $this->flatten($value);
                }, $fields);
                $ctx->ok();
            }
        }

        (new Filesystem())->mkdir($this->exportDir);
        $name = sprintf('%d-%s-%s.%s', $ctx->job['id'], strtolower($ctx->schema['class']['name']), date('Ymd-His'), $options['format']);
        $path = $this->exportDir . '/' . $name;
        $options['format'] === 'xlsx' ? $this->writeXlsx($path, $rows) : $this->writeCsv($path, $rows);
        $ctx->setResult(['file' => $name]);
    }

    public function path(string $file): ?string
    {
        $path = $this->exportDir . '/' . basename($file);

        return is_file($path) ? $path : null;
    }

    /** Grid values to plain text: labels for options and relations, paths for assets. */
    private function flatten(mixed $value): string|int|float
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'Yes' : 'No',
            is_int($value), is_float($value) => $value,
            is_string($value) => $value,
            is_array($value) && array_is_list($value) => implode(', ', array_map(fn ($v) => (string) $this->flatten($v), $value)),
            is_array($value) && array_key_exists('unit', $value) => trim($this->flatten($value['value'] ?? null) . ' ' . ($value['unitLabel'] ?? $value['unit'] ?? '')),
            is_array($value) => (string) ($value['label'] ?? $value['name'] ?? $value['path'] ?? $value['filename'] ?? json_encode($value)),
            default => (string) $value,
        };
    }

    private function writeCsv(string $path, array $rows): void
    {
        $fh = fopen($path, 'wb');
        fwrite($fh, "\xEF\xBB\xBF"); // BOM, so Excel reads UTF-8
        foreach ($rows as $row) {
            fputcsv($fh, $row, ',', '"', '');
        }
        fclose($fh);
    }

    private function writeXlsx(string $path, array $rows): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1', true);
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    private function cleanup(): void
    {
        foreach (glob($this->exportDir . '/*') ?: [] as $file) {
            if (filemtime($file) < time() - self::KEEP_DAYS * 86400) {
                @unlink($file);
            }
        }
    }
}
