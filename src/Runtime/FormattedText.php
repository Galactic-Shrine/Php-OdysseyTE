<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Exception\TemplateException;

/**
 * [EN] Keep generated tags separate from the original text until the final HTML output.
 * [FR] Sépare les balises générées du texte initial jusqu’au rendu HTML final.
 *
 * @internal
 */
final readonly class FormattedText implements \Stringable {

    private function __construct(private string $Text, private string $Html) {}

    public function __toString(): string {

        return $this->Text;
    }

    public function Html(): string {

        return $this->Html;
    }

    public static function LineBreaks(mixed $Value): self {

        $Text = self::Source($Value);

        return new self($Text, nl2br(self::Escape($Text), false));
    }

    /**
     * [EN] Display the source literally. A language label only selects a CSS class.
     * [FR] Affiche la source littéralement. Le langage sert uniquement à nommer une classe CSS.
     */
    public static function Code(mixed $Value, mixed $Language = ''): self {

        $Text = self::Source($Value);
        if (!is_string($Language) || ($Language !== '' && !preg_match('/\A[a-z0-9][a-z0-9_+#.-]{0,31}\z/iD', $Language))) {
            throw new TemplateException('Invalid code language label.');
        }
        $Class = $Language === '' ? '' : ' class="language-' . $Language . '"';

        return new self($Text, '<pre><code' . $Class . '>' . self::Escape($Text) . '</code></pre>');
    }

    public static function Markdown(mixed $Value): self {

        $Text = self::Source($Value);

        return new self($Text, Markdown::Render($Text));
    }

    private static function Source(mixed $Value): string {

        if ($Value !== null && !is_scalar($Value) && !$Value instanceof Markup && !$Value instanceof self) {
            throw new TemplateException('Expected text for display.');
        }

        return (string) $Value;
    }

    public static function Escape(string $Text): string {

        return htmlspecialchars($Text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', true);
    }
}
