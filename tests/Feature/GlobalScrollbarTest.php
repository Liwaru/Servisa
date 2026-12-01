<?php

namespace Tests\Feature;

use Tests\TestCase;

class GlobalScrollbarTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    public function test_shared_styles_hide_scrollbars_without_disabling_scroll_or_focus(): void
    {
        foreach (['/', '/login', '/register'] as $path) {
            $this->get($path)->assertOk()->assertSee('css/servisa-global.css');
        }
        $css = file_get_contents(public_path('css/servisa-global.css'));
        $this->assertStringContainsString('scrollbar-width: none', $css);
        $this->assertStringContainsString('*::-webkit-scrollbar', $css);
        $this->assertDoesNotMatchRegularExpression('/overflow\s*:|outline\s*:|pointer-events\s*:/', $css);
    }
}
