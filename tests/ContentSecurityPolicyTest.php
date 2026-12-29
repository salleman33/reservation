<?php

namespace GlpiPlugin\Reservation\Tests;

/**
 * GLPI 12.0.4 and later only sends its Content-Security-Policy when all the active plugins declare
 * that they are compatible with it. This policy blocks the inline scripts and event handlers.
 */
final class ContentSecurityPolicyTest extends ReservationTestCase
{
    public function testPluginIsDeclaredCompliant(): void
    {
        $this->assertTrue(plugin_version_reservation()['csp_compliant']);
    }

    public function testNoInlineScript(): void
    {
        $root = dirname(__DIR__);
        $files = array_merge(
            (array) glob($root . '/templates/*.twig'),
            (array) glob($root . '/front/*.php'),
            (array) glob($root . '/inc/*.php'),
        );
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/<script\b|javascript:|\son[a-z]+\s*=\s*["\']|\bon(click|change|submit)\b/i',
                (string) file_get_contents((string) $file),
                basename((string) $file) . ' contains JavaScript: move it to public/js/tools.js',
            );
        }
    }

    /**
     * An action without a function in tools.js would do nothing when it is clicked
     */
    public function testActionsOfTemplatesExist(): void
    {
        $root = dirname(__DIR__);
        $script = (string) file_get_contents($root . '/public/js/tools.js');
        $templates = implode('', array_map(
            static fn($file) => (string) file_get_contents((string) $file),
            (array) glob($root . '/templates/*.twig'),
        ));

        preg_match_all('/data-reservation-action="(\w+)"|_self\.(?:move|image)_button\(\'(\w+)\'/', $templates, $matches);
        $actions = array_unique(array_filter(array_merge($matches[1], $matches[2])));
        $this->assertNotEmpty($actions);

        foreach ($actions as $action) {
            $this->assertStringContainsString("\n   $action: (", $script);
        }
    }
}
