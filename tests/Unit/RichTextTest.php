<?php

namespace Tests\Unit;

use App\Support\RichText;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public function test_rich_text_keeps_requested_formats_and_removes_unsafe_html(): void
    {
        $safeHtml = RichText::sanitize('<p><strong>Bold</strong>, <em>italic</em>, <u>underlined</u><img src=x onerror=alert(1)><script>alert(1)</script></p>');

        $this->assertStringContainsString('<strong>Bold</strong>', $safeHtml);
        $this->assertStringContainsString('<em>italic</em>', $safeHtml);
        $this->assertStringContainsString('<u>underlined</u>', $safeHtml);
        $this->assertStringNotContainsString('<img', $safeHtml);
        $this->assertStringNotContainsString('onerror', $safeHtml);
        $this->assertStringNotContainsString('<script', $safeHtml);
        $this->assertStringNotContainsString('alert(1)', $safeHtml);
    }

    public function test_plain_text_is_suitable_for_search_and_similarity(): void
    {
        $this->assertSame(
            'A web based system for student records.',
            RichText::plainText('<p>A <strong>web based system</strong> for <em>student records</em>.</p>'),
        );
    }

    public function test_existing_plain_text_is_safely_loaded_into_the_editor(): void
    {
        $html = RichText::editorHtml('Legacy <Format> Study');

        $this->assertSame('<p>Legacy &lt;Format&gt; Study</p>', $html);
        $this->assertSame('Legacy <Format> Study', RichText::plainText($html));
    }
}
