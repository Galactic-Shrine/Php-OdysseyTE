<?php declare(strict_types=1);

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Runtime\Markup;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DisplayFiltersTest extends TestCase {

    private function Render(string $Filter, mixed $Value): string {

        $Engine = new Environment(new ArrayLoader());

        return $Engine->RenderString('{{ value|' . $Filter . ' }}', ['value' => $Value]);
    }

    #[Test]
    public function UrlEncodesOneComponent(): void {

        foreach (['url_encode', 'URLENCODE', 'UrlEncode', 'Encoder_Url'] as $Name) {
            self::assertSame('A_b%20%2F%3F%26%2B%25~%C3%A9', $this->Render($Name, 'A_b /?&+%~é'));
        }
        self::assertSame('', $this->Render('url_encode', null));
        self::assertSame('0', $this->Render('url_encode', 0));
        self::assertSame('%3Cb%3E', $this->Render('url_encode', new Markup('<b>')));
    }

    #[Test]
    public function JsonRoundTripsThroughQuotedHtml(): void {

        $Data = ['texte' => "été 👋 &lt; </script> \"'&", 'list' => [0, 3.0, null, false]];
        $Encoded = $this->Render('Json_Encode', $Data);
        self::assertSame($Encoded, $this->Render('encoder_json', $Data));
        self::assertStringContainsString('&quot;texte&quot;', $Encoded);
        self::assertStringNotContainsString('<', $Encoded);
        self::assertStringNotContainsString('"', $Encoded);
        self::assertStringNotContainsString("'", $Encoded);
        self::assertSame($Data, json_decode(html_entity_decode($Encoded, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame('null', $this->Render('json_encode', null));
        self::assertSame('[]', $this->Render('json_encode', []));
    }

    #[Test]
    public function InvalidDataCannotLeakOrInvokeObjects(): void {

        $Object = new class implements JsonSerializable, Stringable {
            public function jsonSerialize(): mixed {
                throw new LogicException('Serializer must not run.');
            }

            public function __toString(): string {
                throw new LogicException('Conversion must not run.');
            }
        };
        $Cyclic = [];
        $Cyclic[] = &$Cyclic;
        foreach ([
            ['json_encode', ['private' => $Object]], ['json_encode', $Cyclic], ['json_encode', NAN],
            ['json_encode', "private\xFF"], ['url_encode', []], ['code', $Object], ['markdown', $Object],
            ['nl2br', []], ['code("private label")', 'private'],
        ] as [$Filter, $Value]) {
            try {
                $this->Render($Filter, $Value);
                self::fail('Expected a controlled error.');
            } catch (TemplateException $Error) {
                self::assertStringNotContainsString('private', $Error->getMessage());
            }
        }
        $Engine = new Environment(new ArrayLoader(), MaxLoopIterations: 2);
        self::assertSame('[[1]]', $Engine->RenderString('{{ v|json_encode }}', ['v' => [[1]]]));
        $this->expectException(TemplateException::class);
        $Engine->RenderString('{{ v|json_encode }}', ['v' => [[1, 2]]]);
    }

    #[Test]
    public function BreaksPreserveLineEndingsAndEscapeTheSource(): void {

        $Text = new Markup("<b>\r\n\"&\"\ré\n🌸");
        $Expected = "&lt;b&gt;<br>\r\n&quot;&amp;&quot;<br>\ré<br>\n🌸";
        self::assertSame($Expected, $this->Render('Nl2br', $Text));
        self::assertSame($Expected, $this->Render('sauts_de_ligne', $Text));
        self::assertSame('', $this->Render('nl2br', null));
    }

    #[Test]
    public function CodeIsNeverCompiledOrEvaluated(): void {

        $Text = "<?php echo 123; ?>\n{{ absent }} {% include \"absent\" %}\n</code></pre><img>&lt;é";
        $Expected = '<pre><code class="language-php">' . htmlspecialchars($Text, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</code></pre>';
        self::assertSame($Expected, $this->Render('Code("php")', $Text));
        self::assertSame($Expected, $this->Render('extrait_code("php")', new Markup($Text)));
        self::assertSame('<pre><code></code></pre>', $this->Render('code', null));
        self::assertSame('<pre><code>�</code></pre>', $this->Render('code', "\xFF"));
        self::assertSame('&lt;B&gt;', $this->Render('code|upper', '<b>'));
    }

    #[Test]
    public function MarkdownProducesOnlyFixedTags(): void {

        $Source = "# 🌸\r\n\r\n**été** et *texte* `**brut**`\n- a\n- <b>\n```php\n{{ absent }}\n```";
        $Expected = "<h1>🌸</h1>\n<p><strong>été</strong> et <em>texte</em> <code>**brut**</code></p>\n"
            . "<ul><li>a</li>\n<li>&lt;b&gt;</li></ul>\n" . '<pre><code class="language-php">{{ absent }}</code></pre>';
        self::assertSame($Expected, $this->Render('Markdown', $Source));
        self::assertSame($Expected, $this->Render('TexteMarkdown', $Source));
        self::assertSame('', $this->Render('markdown', ''));
        self::assertSame('<pre><code>&lt;b&gt;</code></pre>', $this->Render('markdown', "```\n<b>"));
        $Text = '<script>texte</script> ![image](https://example.invalid) [lien](test) &lt;';
        self::assertSame('<p>' . htmlspecialchars($Text, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</p>',
            $this->Render('markdown', new Markup($Text)));
    }

    #[Test]
    public function DisplayTagsStayOutOfAttributesRawTextAndCommentsAcrossIncludes(): void {

        foreach (['code', 'markdown', 'nl2br'] as $Filter) {
            $Insert = '{% include "part" %}';
            $Engine = new Environment(new ArrayLoader([
                'part' => '{{ text|' . $Filter . ' }}',
                'main' => '<i title="' . $Insert . '"></i><script>' . $Insert . '</script><!--' . $Insert . '-->'
                    . '<textarea>' . $Insert . '</textarea>' . $Insert,
            ]));
            foreach (["<a>\n", '**é**', '"'] as $Text) {
                self::assertSame('<i title=""></i><script></script><!----><textarea></textarea>' . $this->Render($Filter, $Text),
                    $Engine->Render('main', ['text' => $Text]));
            }
        }
    }

    #[Test]
    public function CollisionsAreAtomicForPluginsAndApplications(): void {

        $Plugins = new PluginManager();
        $Engine = new Environment(new ArrayLoader());
        $Echo = static fn ($Value) => $Value;
        foreach (['UrlEncode', 'Encoder_Url', 'JsonEncode', 'EncoderJson', 'NL_2_BR', 'SautsDeLigne',
            'Mark_Down', 'TexteMarkdown', 'Code', 'ExtraitCode'] as $Name) {
            try {
                $Plugins->Register('test', ['free' => $Echo], true, ['free' => [$Name]]);
                self::fail('Unexpected plugin registration.');
            } catch (InvalidArgumentException) {
                self::assertSame([], $Plugins->Catalog());
            }
            try {
                $Engine->RegisterFilter('free', $Echo, [$Name]);
                self::fail('Unexpected application registration.');
            } catch (InvalidArgumentException) {
                self::assertSame('A%20B', $Engine->RenderString('{{ "A B"|url_encode }}'));
            }
        }
        $Engine->RegisterFilter('free', $Echo);
        self::assertSame('&lt;ok&gt;', $Engine->RenderString('{{ "<ok>"|free }}'));
    }
}
