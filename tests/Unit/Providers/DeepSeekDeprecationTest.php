<?php

declare(strict_types=1);

namespace SuperAgent\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use SuperAgent\Providers\ModelCatalog;
use SuperAgent\Providers\ModelResolver;

/**
 * `deepseek-chat` / `deepseek-reasoner` (retired 2026-07-24) and
 * `deepseek-v4-flash` (retired, auto-routed to `deepseek-flash`) are gone
 * from the catalog; the two current ids carry no deprecation. The
 * one-shot resolver warning itself is exercised with a registered
 * deprecated row so it stays covered without a real retired model.
 */
class DeepSeekDeprecationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ModelCatalog::clearOverrides();
        ModelResolver::reset();
    }

    protected function tearDown(): void
    {
        ModelCatalog::clearOverrides();
        ModelResolver::reset();
    }

    public function test_retired_ids_are_not_in_the_catalog(): void
    {
        foreach (['deepseek-chat', 'deepseek-reasoner', 'deepseek-v4-flash'] as $id) {
            $this->assertNull(ModelCatalog::model($id), "{$id} is retired and must not be listed");
        }
    }

    public function test_current_models_have_no_deprecation(): void
    {
        $this->assertNull(ModelCatalog::deprecation('deepseek-flash'));
        $this->assertNull(ModelCatalog::deprecation('deepseek-v4-pro'));
    }

    public function test_unknown_model_returns_null_deprecation(): void
    {
        $this->assertNull(ModelCatalog::deprecation('totally-fake-model-xyz'));
    }

    public function test_resolver_warns_once_for_a_deprecated_id(): void
    {
        ModelCatalog::register('deepseek-test-sunset', [
            'provider' => 'deepseek',
            'input' => 0.1,
            'output' => 0.2,
            'deprecated_until' => '2099-01-01',
            'replaced_by' => 'deepseek-flash',
        ]);

        $log = tempnam(sys_get_temp_dir(), 'deepseek_dep_');
        $prev = ini_set('error_log', $log);

        try {
            ModelResolver::resolve('deepseek-test-sunset');
            ModelResolver::resolve('deepseek-test-sunset');

            $contents = (string) file_get_contents($log);
            $this->assertSame(1, substr_count($contents, "model 'deepseek-test-sunset' is deprecated"));
            $this->assertStringContainsString('deepseek-flash', $contents);
        } finally {
            ini_set('error_log', $prev !== false ? $prev : '');
            @unlink($log);
        }
    }

    public function test_suppress_env_silences_warning(): void
    {
        ModelCatalog::register('deepseek-test-sunset', [
            'provider' => 'deepseek',
            'input' => 0.1,
            'output' => 0.2,
            'deprecated_until' => '2099-01-01',
            'replaced_by' => 'deepseek-flash',
        ]);

        $log = tempnam(sys_get_temp_dir(), 'deepseek_dep_');
        $prev = ini_set('error_log', $log);
        $prevEnv = getenv('SUPERAGENT_SUPPRESS_DEPRECATION');
        putenv('SUPERAGENT_SUPPRESS_DEPRECATION=1');

        try {
            ModelResolver::resolve('deepseek-test-sunset');
            $contents = (string) file_get_contents($log);
            $this->assertStringNotContainsString('deprecated', $contents);
        } finally {
            putenv('SUPERAGENT_SUPPRESS_DEPRECATION' . ($prevEnv === false ? '' : '=' . $prevEnv));
            ini_set('error_log', $prev !== false ? $prev : '');
            @unlink($log);
        }
    }

    public function test_resolver_does_not_warn_for_current_model(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'deepseek_dep_');
        $prev = ini_set('error_log', $log);

        try {
            ModelResolver::resolve('deepseek-flash');
            ModelResolver::resolve('deepseek-v4-pro');

            $contents = (string) file_get_contents($log);
            $this->assertStringNotContainsString('deprecated', $contents);
        } finally {
            ini_set('error_log', $prev !== false ? $prev : '');
            @unlink($log);
        }
    }
}
