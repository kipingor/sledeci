<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Static checks for Wayfinder-generated route helpers (no Laravel boot required).
 */
class WayfinderRouteHelpersTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    public function test_route_helper_modules_exist(): void
    {
        foreach ([
            '/resources/js/wayfinder/index.ts',
            '/resources/js/routes/web/index.ts',
            '/resources/js/routes/web/leads/index.ts',
            '/resources/js/routes/web/ai/index.ts',
            '/resources/js/routes/web/workflows/index.ts',
        ] as $rel) {
            $path = $this->root.$rel;
            $this->assertFileExists($path, $path);
        }
    }

    public function test_leads_helper_covers_bulk_operations(): void
    {
        $src = file_get_contents($this->root.'/resources/js/routes/web/leads/index.ts');
        foreach (['bulkImport', 'bulkDelete', 'bulkExport', 'bulkUpdateStatus', 'bulkAssign', 'bulkUpdateStage', '/leads/import'] as $needle) {
            $this->assertStringContainsString($needle, $src);
        }
    }

    public function test_ai_helper_covers_insights_endpoints(): void
    {
        $src = file_get_contents($this->root.'/resources/js/routes/web/ai/index.ts');
        foreach (['pipelineHealth', 'batchScore', 'leadInsights', '/ai/pipeline-health'] as $needle) {
            $this->assertStringContainsString($needle, $src);
        }
    }

    public function test_workflows_helper_and_page_exist(): void
    {
        $src = file_get_contents($this->root.'/resources/js/routes/web/workflows/index.ts');
        $this->assertStringContainsString('toggle', $src);
        $this->assertStringContainsString("url: '/workflows'", $src);
        $this->assertFileExists($this->root.'/resources/js/pages/workflows/index.tsx');
    }
}
