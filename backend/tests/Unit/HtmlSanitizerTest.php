<?php

declare(strict_types=1);

namespace SmartPark\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SmartPark\Services\HtmlSanitizer;

final class HtmlSanitizerTest extends TestCase
{
    private HtmlSanitizer $s;

    protected function setUp(): void
    {
        $this->s = new HtmlSanitizer(null);
    }

    public function testDopusteniHtmlOstaje(): void
    {
        $html = '<p>Zbog radova je ulaz <strong>privremeno sužen</strong>.</p><ul><li>Sat: 2,00 EUR</li></ul>';
        self::assertSame($html, $this->s->ocisti($html));
    }

    public function testSkripteIDogadajiSeUklanjaju(): void
    {
        $cisto = $this->s->ocisti('<p onclick="alert(1)">Tekst</p><script>alert("xss")</script><img src=x onerror=alert(1)>');
        self::assertSame('<p>Tekst</p>', $cisto);
    }

    public function testJavascriptPoveznicaSeUklanja(): void
    {
        $cisto = $this->s->ocisti('<p><a href="javascript:alert(1)">klik</a> <a href="https://example.test/x">ok</a></p>');
        self::assertStringNotContainsString('javascript:', $cisto);
        self::assertStringContainsString('href="https://example.test/x"', $cisto);
    }

    public function testStiloviIIframeSeUklanjaju(): void
    {
        $cisto = $this->s->ocisti('<p style="color:red">A</p><iframe src="https://example.test"></iframe><style>p{}</style>');
        self::assertSame('<p>A</p>', $cisto);
    }

    public function testSadrzajBezTeksta(): void
    {
        self::assertFalse(HtmlSanitizer::imaTeksta($this->s->ocisti('<script>alert(1)</script><p> </p>')));
        self::assertTrue(HtmlSanitizer::imaTeksta('<p>Obavijest</p>'));
    }
}
