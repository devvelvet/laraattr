<?php

declare(strict_types=1);

namespace LaraAttr\Docs;

/**
 * Translates Laravel validation rules into OpenAPI 3.0 schema fragments.
 *
 * Two-pass design: pass 1 nails down the type/format/modifiers, pass 2 applies
 * constraints (min/max/in) that need to know whether the field is numeric or
 * string-shaped. This means rule order in the source string doesn't matter:
 * `string|max:255` and `max:255|string` produce the same result.
 */
final class RuleConverter
{
    /**
     * @param  string|array<int, string> $rules
     * @return array{required: bool, schema: array<string, mixed>}
     */
    public function convert(string|array $rules): array
    {
        $tokens = $this->tokenize($rules);

        $required = false;
        $nullable = false;
        $type = 'string';
        $format = null;

        // Pass 1: type, format, modifiers.
        foreach ($tokens as [$name, $param]) {
            switch ($name) {
                case 'required': $required = true; break;
                case 'nullable': $nullable = true; break;
                case 'string':   $type = 'string'; break;
                case 'integer':
                case 'int':      $type = 'integer'; break;
                case 'numeric':  $type = 'number'; break;
                case 'boolean':
                case 'bool':     $type = 'boolean'; break;
                case 'array':    $type = 'array'; break;
                case 'email':    $type = 'string'; $format = 'email'; break;
                case 'url':      $type = 'string'; $format = 'uri'; break;
                case 'uuid':     $type = 'string'; $format = 'uuid'; break;
                case 'date':     $type = 'string'; $format = 'date'; break;
                case 'date_format':
                                 $type = 'string'; $format = 'date-time'; break;
            }
        }

        // Pass 2: constraints (now type is settled).
        $extras = [];
        $enum = null;
        foreach ($tokens as [$name, $param]) {
            switch ($name) {
                case 'min':
                    if ($param === null) break;
                    if (in_array($type, ['integer', 'number'], true)) {
                        $extras['minimum'] = (int) $param;
                    } else {
                        $extras['minLength'] = (int) $param;
                    }
                    break;
                case 'max':
                    if ($param === null) break;
                    if (in_array($type, ['integer', 'number'], true)) {
                        $extras['maximum'] = (int) $param;
                    } else {
                        $extras['maxLength'] = (int) $param;
                    }
                    break;
                case 'in':
                    if ($param === null) break;
                    $enum = array_map('trim', explode(',', $param));
                    break;
            }
        }

        $schema = ['type' => $type];
        if ($format !== null) {
            $schema['format'] = $format;
        }
        foreach ($extras as $k => $v) {
            $schema[$k] = $v;
        }
        if ($enum !== null) {
            $schema['enum'] = $enum;
        }
        if ($nullable) {
            $schema['nullable'] = true;
        }

        return ['required' => $required, 'schema' => $schema];
    }

    /**
     * @param  string|array<int, string> $rules
     * @return array<int, array{0: string, 1: ?string}>
     */
    private function tokenize(string|array $rules): array
    {
        $list = is_array($rules) ? $rules : explode('|', $rules);
        $out = [];

        foreach ($list as $rule) {
            $rule = trim((string) $rule);
            if ($rule === '') {
                continue;
            }
            $parts = explode(':', $rule, 2);
            $out[] = [$parts[0], $parts[1] ?? null];
        }

        return $out;
    }
}
