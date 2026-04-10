<?php

declare(strict_types=1);

namespace LaraAttr\Docs;

use LaraAttr\Attributes\ApiResource;
use LaraAttr\Attributes\Middleware;
use LaraAttr\Attributes\Paginate;
use LaraAttr\Attributes\Schema as SchemaAttribute;
use LaraAttr\Attributes\Searchable;
use LaraAttr\Attributes\SoftDelete;
use LaraAttr\Attributes\Sortable;
use LaraAttr\Resolvers\SchemaResolver;
use LaraAttr\Schema\SchemaDefinition;
use ReflectionClass;

final class OpenApiBuilder
{
    public function __construct(
        private readonly SchemaResolver $schemas,
        private readonly RuleConverter $rules,
    ) {
    }

    /**
     * @param  array<int, class-string> $modelClasses
     * @param  array<string, mixed>     $info
     * @return array<string, mixed>
     */
    public function build(array $modelClasses, array $info = []): array
    {
        $paths = [];
        $componentSchemas = [];
        $usesAuth = false;
        $tags = [];

        foreach ($modelClasses as $modelClass) {
            $modelInfo = $this->describeModel($modelClass);

            foreach ($modelInfo['paths'] as $path => $ops) {
                $paths[$path] = array_merge($paths[$path] ?? [], $ops);
            }
            foreach ($modelInfo['schemas'] as $name => $schema) {
                $componentSchemas[$name] = $schema;
            }

            $usesAuth = $usesAuth || $modelInfo['usesAuth'];

            if (! in_array($modelInfo['tag'], $tags, true)) {
                $tags[] = $modelInfo['tag'];
            }
        }

        ksort($paths);
        ksort($componentSchemas);

        $spec = [
            'openapi' => '3.0.3',
            'info' => array_merge([
                'title'   => 'LaraAttr API',
                'version' => '1.0.0',
            ], $info),
            'paths' => $paths,
            'components' => [
                'schemas' => $componentSchemas,
            ],
        ];

        if ($tags !== []) {
            $spec['tags'] = array_map(fn (string $name): array => ['name' => $name], $tags);
        }

        if ($usesAuth) {
            $spec['components']['securitySchemes'] = [
                'bearerAuth' => [
                    'type'   => 'http',
                    'scheme' => 'bearer',
                ],
            ];
        }

        return $spec;
    }

    /**
     * @param  class-string $modelClass
     * @return array{paths: array<string, array<string, mixed>>, schemas: array<string, mixed>, usesAuth: bool, tag: string}
     */
    private function describeModel(string $modelClass): array
    {
        $reflection = new ReflectionClass($modelClass);

        /** @var ApiResource $api */
        $api = $reflection->getAttributes(ApiResource::class)[0]->newInstance();
        $prefix = '/'.trim($api->prefix, '/');
        $tag = $api->name ?? str_replace('/', '_', trim($prefix, '/'));
        $only = $api->only;

        // Auth detection — any middleware starting with `auth` flips on
        // bearer security for every operation on this model.
        $usesAuth = false;
        foreach ($reflection->getAttributes(Middleware::class) as $attr) {
            /** @var Middleware $instance */
            $instance = $attr->newInstance();
            foreach ($instance->middleware as $m) {
                if (str_starts_with($m, 'auth')) {
                    $usesAuth = true;
                    break 2;
                }
            }
        }
        $security = $usesAuth ? [['bearerAuth' => []]] : null;

        // Component schemas (request/response).
        $modelName = $reflection->getShortName();
        $componentSchemas = [];

        $schemaAttrs = $reflection->getAttributes(SchemaAttribute::class);
        if ($schemaAttrs !== []) {
            /** @var SchemaAttribute $sa */
            $sa = $schemaAttrs[0]->newInstance();
            $def = $this->schemas->resolve($sa->class);

            $componentSchemas[$modelName]            = $this->buildResponseSchema($def);
            $componentSchemas[$modelName.'Request']  = $this->buildRequestSchema($def);

            $responseRef = ['$ref' => '#/components/schemas/'.$modelName];
            $requestRef  = ['$ref' => '#/components/schemas/'.$modelName.'Request'];
        } else {
            $componentSchemas[$modelName] = ['type' => 'object'];
            $responseRef = ['$ref' => '#/components/schemas/'.$modelName];
            $requestRef  = ['type' => 'object'];
        }

        // Query parameters from v0.2 attributes (only relevant for index).
        $queryParams = [];
        $isPaginated = false;

        $searchAttrs = $reflection->getAttributes(Searchable::class);
        if ($searchAttrs !== []) {
            /** @var Searchable $s */
            $s = $searchAttrs[0]->newInstance();
            $queryParams[] = $this->buildQueryParam(
                $s->param,
                'string',
                'Free-text search across: '.implode(', ', $s->columns)
            );
        }

        $sortAttrs = $reflection->getAttributes(Sortable::class);
        if ($sortAttrs !== []) {
            /** @var Sortable $so */
            $so = $sortAttrs[0]->newInstance();
            $queryParams[] = $this->buildQueryParam(
                $so->param,
                'string',
                'Sort by one of: '.implode(', ', $so->columns).'. Prefix with `-` for descending.'
            );
        }

        $pageAttrs = $reflection->getAttributes(Paginate::class);
        if ($pageAttrs !== []) {
            /** @var Paginate $p */
            $p = $pageAttrs[0]->newInstance();
            $isPaginated = true;
            $queryParams[] = $this->buildQueryParam('page', 'integer', 'Page number (1-based).');
            $queryParams[] = $this->buildQueryParam(
                $p->param,
                'integer',
                "Items per page (default {$p->perPage}, max {$p->maxPerPage})."
            );
        }

        // Build paths.
        $paths = [];
        $collectionPath = $prefix;
        $itemPath       = $prefix.'/{id}';

        if (in_array('index', $only, true)) {
            $paths[$collectionPath]['get'] = $this->op(
                tag:        $tag,
                summary:    "List $modelName",
                security:   $security,
                parameters: $queryParams,
                responses:  [
                    '200' => [
                        'description' => 'OK',
                        'content' => [
                            'application/json' => [
                                'schema' => $isPaginated
                                    ? $this->paginatedSchema($responseRef)
                                    : ['type' => 'array', 'items' => $responseRef],
                            ],
                        ],
                    ],
                ],
            );
        }

        if (in_array('store', $only, true)) {
            $paths[$collectionPath]['post'] = $this->op(
                tag:         $tag,
                summary:     "Create $modelName",
                security:    $security,
                requestBody: $this->jsonRequestBody($requestRef),
                responses:   [
                    '201' => $this->jsonResponse('Created', $responseRef),
                    '422' => $this->validationErrorResponse(),
                ],
            );
        }

        if (in_array('show', $only, true)) {
            $paths[$itemPath]['get'] = $this->op(
                tag:        $tag,
                summary:    "Show $modelName",
                security:   $security,
                parameters: [$this->idParam()],
                responses:  [
                    '200' => $this->jsonResponse('OK', $responseRef),
                    '404' => $this->notFoundResponse(),
                ],
            );
        }

        if (in_array('update', $only, true)) {
            $update = $this->op(
                tag:         $tag,
                summary:     "Update $modelName",
                security:    $security,
                parameters:  [$this->idParam()],
                requestBody: $this->jsonRequestBody($requestRef),
                responses:   [
                    '200' => $this->jsonResponse('OK', $responseRef),
                    '404' => $this->notFoundResponse(),
                    '422' => $this->validationErrorResponse(),
                ],
            );
            $paths[$itemPath]['put']   = $update;
            $paths[$itemPath]['patch'] = $update;
        }

        if (in_array('destroy', $only, true)) {
            $paths[$itemPath]['delete'] = $this->op(
                tag:        $tag,
                summary:    "Delete $modelName",
                security:   $security,
                parameters: [$this->idParam()],
                responses:  [
                    '204' => ['description' => 'No Content'],
                    '404' => $this->notFoundResponse(),
                ],
            );
        }

        if ($reflection->getAttributes(SoftDelete::class) !== []) {
            $paths[$itemPath.'/restore']['post'] = $this->op(
                tag:        $tag,
                summary:    "Restore $modelName",
                security:   $security,
                parameters: [$this->idParam()],
                responses:  [
                    '200' => $this->jsonResponse('OK', $responseRef),
                    '404' => $this->notFoundResponse(),
                ],
            );
        }

        return [
            'paths'    => $paths,
            'schemas'  => $componentSchemas,
            'usesAuth' => $usesAuth,
            'tag'      => $tag,
        ];
    }

    /** @return array<string, mixed> */
    private function buildResponseSchema(SchemaDefinition $def): array
    {
        $properties = [];
        $hiddenSet  = array_flip($def->hidden);

        foreach ($def->rules as $field => $rule) {
            if (isset($hiddenSet[$field])) {
                continue;
            }
            $converted = $this->rules->convert($rule);
            $properties[$field] = $converted['schema'];
        }

        $schema = ['type' => 'object'];
        if ($properties !== []) {
            $schema['properties'] = $properties;
        }

        return $schema;
    }

    /** @return array<string, mixed> */
    private function buildRequestSchema(SchemaDefinition $def): array
    {
        $properties = [];
        $required   = [];

        foreach ($def->rules as $field => $rule) {
            $converted = $this->rules->convert($rule);
            $properties[$field] = $converted['schema'];
            if ($converted['required']) {
                $required[] = $field;
            }
        }

        $schema = ['type' => 'object'];
        if ($properties !== []) {
            $schema['properties'] = $properties;
        }
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed> $itemRef
     * @return array<string, mixed>
     */
    private function paginatedSchema(array $itemRef): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'data'         => ['type' => 'array', 'items' => $itemRef],
                'current_page' => ['type' => 'integer'],
                'per_page'     => ['type' => 'integer'],
                'total'        => ['type' => 'integer'],
                'last_page'    => ['type' => 'integer'],
                'from'         => ['type' => 'integer', 'nullable' => true],
                'to'           => ['type' => 'integer', 'nullable' => true],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function buildQueryParam(string $name, string $type, string $description): array
    {
        return [
            'name'        => $name,
            'in'          => 'query',
            'required'    => false,
            'description' => $description,
            'schema'      => ['type' => $type],
        ];
    }

    /** @return array<string, mixed> */
    private function idParam(): array
    {
        return [
            'name'     => 'id',
            'in'       => 'path',
            'required' => true,
            'schema'   => ['type' => 'integer'],
        ];
    }

    /**
     * @param  array<string, mixed> $schemaRef
     * @return array<string, mixed>
     */
    private function jsonRequestBody(array $schemaRef): array
    {
        return [
            'required' => true,
            'content'  => [
                'application/json' => [
                    'schema' => $schemaRef,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed> $schemaRef
     * @return array<string, mixed>
     */
    private function jsonResponse(string $description, array $schemaRef): array
    {
        return [
            'description' => $description,
            'content'     => [
                'application/json' => [
                    'schema' => $schemaRef,
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function notFoundResponse(): array
    {
        return [
            'description' => 'Not Found',
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'message' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function validationErrorResponse(): array
    {
        return [
            'description' => 'Validation Error',
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'message' => ['type' => 'string'],
                            'errors'  => [
                                'type' => 'object',
                                'additionalProperties' => [
                                    'type'  => 'array',
                                    'items' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Builds an OpenAPI Operation object from named parts.
     *
     * @param  array<int, array<string, mixed>>|null $security
     * @param  array<int, array<string, mixed>>      $parameters
     * @param  array<string, mixed>|null             $requestBody
     * @param  array<string, mixed>                  $responses
     * @return array<string, mixed>
     */
    private function op(
        string $tag,
        string $summary,
        ?array $security = null,
        array $parameters = [],
        ?array $requestBody = null,
        array $responses = [],
    ): array {
        $op = [
            'tags'    => [$tag],
            'summary' => $summary,
        ];
        if ($parameters !== []) {
            $op['parameters'] = $parameters;
        }
        if ($requestBody !== null) {
            $op['requestBody'] = $requestBody;
        }
        if ($responses !== []) {
            $op['responses'] = $responses;
        }
        if ($security !== null) {
            $op['security'] = $security;
        }

        return $op;
    }
}
