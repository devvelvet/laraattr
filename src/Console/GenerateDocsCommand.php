<?php

declare(strict_types=1);

namespace LaraAttr\Console;

use Illuminate\Console\Command;
use LaraAttr\Docs\OpenApiBuilder;
use LaraAttr\Resolvers\ModelDiscoverer;

final class GenerateDocsCommand extends Command
{
    protected $signature = 'laraattr:docs
                            {--output=public/openapi.json : Where to write the spec}
                            {--pretty : Pretty-print the JSON output}';

    protected $description = 'Generate an OpenAPI 3.0 spec from your #[ApiResource] models.';

    public function handle(ModelDiscoverer $discoverer, OpenApiBuilder $builder): int
    {
        /** @var array<string, string> $map */
        $map = (array) config('laraattr.models', []);

        if ($map === []) {
            $this->warn('laraattr.models config is empty — nothing to scan.');

            return self::FAILURE;
        }

        $models = $discoverer->discover($map);

        if ($models === []) {
            $this->warn('No #[ApiResource] models found in: '.implode(', ', array_keys($map)));

            return self::FAILURE;
        }

        $spec = $builder->build($models, [
            'title'   => (string) config('app.name', 'LaraAttr API'),
            'version' => '1.0.0',
        ]);

        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if ($this->option('pretty')) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $json = json_encode($spec, $flags);
        if ($json === false) {
            $this->error('Failed to encode OpenAPI spec to JSON.');

            return self::FAILURE;
        }

        $output = (string) $this->option('output');
        $dir    = dirname($output);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($output, $json);

        $this->info("OpenAPI spec written to: {$output}");
        $this->line(sprintf(
            '  %d models, %d paths, %d schemas',
            count($models),
            count($spec['paths']),
            count($spec['components']['schemas']),
        ));

        return self::SUCCESS;
    }
}
