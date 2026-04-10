<?php

declare(strict_types=1);

namespace LaraAttr\Resolvers;

use LaraAttr\Attributes\ApiResource;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

final class ModelDiscoverer
{
    /**
     * @param  array<string, string> $pathNamespaceMap Map of absolute path => PSR-4 namespace.
     * @return array<int, class-string>
     */
    public function discover(array $pathNamespaceMap): array
    {
        $models = [];

        foreach ($pathNamespaceMap as $path => $namespace) {
            if (! is_dir($path)) {
                continue;
            }

            foreach ((new Finder())->files()->in($path)->name('*.php') as $file) {
                $class = $this->classFromFile($file->getRealPath(), $path, $namespace);

                if ($class === null || ! class_exists($class)) {
                    continue;
                }

                $reflection = new ReflectionClass($class);

                if ($reflection->isAbstract() || $reflection->isInterface() || $reflection->isTrait()) {
                    continue;
                }

                if ($reflection->getAttributes(ApiResource::class) === []) {
                    continue;
                }

                $models[] = $class;
            }
        }

        return $models;
    }

    private function classFromFile(string $file, string $basePath, string $baseNamespace): ?string
    {
        // Normalize the base path. Finder gives us absolute realpaths via
        // SplFileInfo::getRealPath(), so the user-supplied base path must be
        // resolved the same way — otherwise paths containing `..` (e.g.
        // `__DIR__.'/../Models'`) will not match the prefix and every file
        // gets dropped.
        $resolvedBase = realpath($basePath);
        if ($resolvedBase === false) {
            return null;
        }

        $file     = str_replace('\\', '/', $file);
        $basePath = rtrim(str_replace('\\', '/', $resolvedBase), '/').'/';

        if (! str_starts_with($file, $basePath)) {
            return null;
        }

        $relative = substr($file, strlen($basePath));
        $relative = (string) preg_replace('/\.php$/', '', $relative);

        return rtrim($baseNamespace, '\\').'\\'.str_replace('/', '\\', $relative);
    }
}
