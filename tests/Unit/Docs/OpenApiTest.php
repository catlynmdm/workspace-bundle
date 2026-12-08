<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps docs/openapi.yaml in step with the API controllers: every route documented,
 * nothing documented that doesn't exist, and every $ref pointing somewhere.
 */
final class OpenApiTest extends TestCase
{
    private const SPEC = __DIR__ . '/../../../docs/openapi.yaml';
    private const CONTROLLERS = __DIR__ . '/../../../src/Controller/Api';

    private static function spec(): array
    {
        return Yaml::parseFile(self::SPEC);
    }

    /** @return list<string> "METHOD /path" from the Route attributes */
    private static function routes(): array
    {
        $out = [];
        foreach (glob(self::CONTROLLERS . '/*Controller.php') as $file) {
            $class = new \ReflectionClass('Vezo\\CatlynWorkspaceBundle\\Controller\\Api\\' . basename($file, '.php'));
            if ($class->isAbstract()) {
                continue;
            }
            $prefix = '';
            foreach ($class->getAttributes(Route::class) as $attribute) {
                $prefix = $attribute->newInstance()->path ?? '';
            }
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getAttributes(Route::class) as $attribute) {
                    $route = $attribute->newInstance();
                    foreach ($route->methods as $verb) {
                        $out[] = strtoupper($verb) . ' ' . (rtrim($prefix . $route->path, '/') ?: '/');
                    }
                }
            }
        }
        sort($out);

        return $out;
    }

    /** @return list<string> */
    private static function documented(): array
    {
        $out = [];
        foreach (self::spec()['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $verb) {
                $out[] = strtoupper($verb) . ' ' . $path;
            }
        }
        sort($out);

        return $out;
    }

    public function testEveryRouteIsDocumented(): void
    {
        self::assertNotEmpty(self::routes());
        self::assertSame([], array_values(array_diff(self::routes(), self::documented())), 'routes missing from docs/openapi.yaml');
    }

    public function testNothingIsDocumentedThatDoesNotExist(): void
    {
        self::assertSame([], array_values(array_diff(self::documented(), self::routes())), 'documented but no such route');
    }

    public function testPathParametersAreDeclared(): void
    {
        $spec = self::spec();
        foreach ($spec['paths'] as $path => $operations) {
            preg_match_all('/\{(\w+)\}/', $path, $m);
            foreach ($operations as $verb => $operation) {
                $declared = [];
                foreach ($operation['parameters'] ?? [] as $p) {
                    $p = isset($p['$ref']) ? self::resolve($spec, $p['$ref']) : $p;
                    if (($p['in'] ?? null) === 'path') {
                        $declared[] = $p['name'];
                    }
                }
                sort($declared);
                $expected = $m[1];
                sort($expected);
                self::assertSame($expected, $declared, "$verb $path");
                self::assertNotEmpty($operation['responses'] ?? [], "$verb $path has no responses");
            }
        }
    }

    public function testWritesDeclareTheCsrfHeader(): void
    {
        foreach (self::spec()['paths'] as $path => $operations) {
            foreach ($operations as $verb => $operation) {
                if (in_array($verb, ['post', 'put', 'delete'], true)) {
                    self::assertContains(['$ref' => '#/components/parameters/csrf'], $operation['parameters'] ?? [], "$verb $path");
                }
            }
        }
    }

    public function testEveryRefResolves(): void
    {
        $spec = self::spec();
        $refs = [];
        array_walk_recursive($spec, static function ($value, $key) use (&$refs) {
            if ($key === '$ref') {
                $refs[] = $value;
            }
        });

        self::assertNotEmpty($refs);
        foreach (array_unique($refs) as $ref) {
            self::assertNotNull(self::resolve($spec, $ref), "unresolved $ref");
        }
    }

    private static function resolve(array $spec, string $ref): ?array
    {
        $node = $spec;
        foreach (explode('/', substr($ref, 2)) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return null;
            }
            $node = $node[$part];
        }

        return is_array($node) ? $node : null;
    }
}
