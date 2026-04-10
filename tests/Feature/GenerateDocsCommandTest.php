<?php

declare(strict_types=1);

afterEach(function (): void {
    if (isset($this->outputPath) && is_string($this->outputPath) && file_exists($this->outputPath)) {
        @unlink($this->outputPath);
    }
});

it('writes a valid OpenAPI spec to the configured output path', function (): void {
    $this->outputPath = sys_get_temp_dir().'/laraattr_spec_'.uniqid().'.json';

    $this->artisan('laraattr:docs', [
        '--output' => $this->outputPath,
        '--pretty' => true,
    ])->assertSuccessful();

    expect(file_exists($this->outputPath))->toBeTrue();

    $contents = file_get_contents($this->outputPath);
    expect($contents)->toBeString();

    $spec = json_decode((string) $contents, true);
    expect($spec)->toBeArray();
    expect($spec['openapi'])->toBe('3.0.3');
    expect($spec['paths'])->not->toBeEmpty();
    expect($spec['components']['schemas'])->not->toBeEmpty();
});

it('reports the output path on success', function (): void {
    $this->outputPath = sys_get_temp_dir().'/laraattr_spec_'.uniqid().'.json';

    // PendingCommand only reliably captures `info`/`error`/etc — `$this->line()`
    // output isn't always intercepted. So we only assert on the `info` line and
    // verify the spec file separately (the first test in this file already
    // covers spec contents end-to-end).
    $this->artisan('laraattr:docs', ['--output' => $this->outputPath])
        ->assertSuccessful()
        ->expectsOutputToContain('OpenAPI spec written to');
});

it('fails when no models are found', function (): void {
    config()->set('laraattr.models', [
        sys_get_temp_dir().'/nonexistent_'.uniqid() => 'App\\Empty',
    ]);

    $this->outputPath = sys_get_temp_dir().'/laraattr_spec_'.uniqid().'.json';

    $this->artisan('laraattr:docs', ['--output' => $this->outputPath])
        ->assertFailed();

    expect(file_exists($this->outputPath))->toBeFalse();
});
