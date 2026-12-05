<?php

namespace Tests\Unit;

use App\Support\Html;
use PHPUnit\Framework\TestCase;

class HtmlCleanTest extends TestCase
{
    public function test_formatting_from_the_editor_is_kept(): void
    {
        $html = '<h2>Judul</h2><p>Teks <strong>tebal</strong>, <em>miring</em>, <u>garis</u> &amp; <s>coret</s>.</p><ul><li>satu</li><li>dua</li></ul><blockquote><p>Kutipan</p></blockquote><pre><code>x = 1</code></pre><hr><p>baris<br>baru</p><p>H<sub>2</sub>O dan m<sup>2</sup></p>';
        $this->assertSame($html, Html::clean($html));
    }

    public function test_scripts_handlers_and_styles_are_removed(): void
    {
        $out = Html::clean('<p onclick="x()" style="color:red" class="a">Halo</p><script>alert(1)</script><img src=x onerror=alert(1)><iframe src="//jahat"></iframe><style>p{}</style><svg onload=alert(1)></svg>');
        $this->assertSame('<p>Halo</p>', $out);
    }

    public function test_only_safe_links_survive_and_get_a_safe_rel(): void
    {
        $out = Html::clean('<a href="https://kmsidn.com/x" target="_blank" onclick="x()">ok</a> <a href="javascript:alert(1)">js</a> <a href="  JaVa&#x09;Script:alert(1)">js2</a> <a href="data:text/html;base64,AAAA">d</a> <a href="mailto:a@b.id">m</a> <a href="/produk">rel</a> <a href="//jahat.example">cdn</a> <a>kosong</a>');
        $this->assertStringContainsString('<a href="https://kmsidn.com/x" rel="noopener noreferrer nofollow" target="_blank">ok</a>', $out);
        $this->assertStringContainsString('<a href="mailto:a@b.id" rel="noopener noreferrer nofollow">m</a>', $out);
        $this->assertStringContainsString('<a href="/produk" rel="noopener noreferrer nofollow">rel</a>', $out);
        $this->assertStringNotContainsString('javascript', strtolower($out));
        $this->assertStringNotContainsString('data:', $out);
        $this->assertStringNotContainsString('jahat', $out);
        $this->assertStringContainsString('js', $out, 'teks tautan yang dibuang tetap ada');
    }

    public function test_unknown_tags_are_unwrapped_and_text_is_kept(): void
    {
        $this->assertSame('<p>isi <strong>penting</strong></p>', Html::clean('<div><section><p>isi <font color="red"><strong>penting</strong></font></p></section></div>'));
    }

    public function test_unicode_entities_and_empty_input(): void
    {
        $this->assertSame('<p>Rumah Sakit Kasih Ibu — alat kesehatan 😀 &lt;aman&gt;</p>', Html::clean('<p>Rumah Sakit Kasih Ibu — alat kesehatan 😀 &lt;aman&gt;</p>'));
        $this->assertSame('', Html::clean(null));
        $this->assertSame('', Html::clean('   '));
        $this->assertSame('', Html::clean('<script>alert(1)</script>'));
        $this->assertSame('<p>a</p>', Html::clean('<p>a</p><!-- komentar <script> -->'));
    }
}
