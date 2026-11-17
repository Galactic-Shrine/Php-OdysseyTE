# Odyssey TE — Odyssey Template Engine

**Standalone library:** `galactic-shrine/odyssey` · **Namespace:** `GalacticShrine\Odyssey\` · **PHP 8.4+**

Odyssey is an independently maintained template engine inspired by Twig's ergonomics. It **does not depend on Twig, Symfony or Ender**. Ender web applications install it by default through `ender/webapp` and `ender/odyssey-bridge`; CLI and API applications do not need it.

## Alpha.3 scope (plus alpha.2 template features)

- `{{ variable }}` autoescapes HTML by default; `{{ user.name }}` reads array elements or explicitly supplied public object properties.
- `{% if condition %}...{% else %}...{% endif %}` with comparisons, `and`, `or`, `not`.
- `{% for item in items %}...{% endfor %}`, `loop.index`, bounded iteration.
- `{% include "partial.odyssey" %}` with path traversal, symlink escape and include cycle protection.
- `{% plugins ["example"] %}` selects **already registered and enabled** filters only. Disabled plugins are never activated by templates.
- Standard filters: `upper`, `lower`, `length`, `default`, `escape`. Ender web wiring adds `trans` for `TextManager`.
- Inheritance with `extends`, named blocks and dedicated `parent()`; isolated components via `{% component "card.odyssey" with props %}`.
- Memory cache, plus optional persistent JSON-only compilation cache keyed to source hash.

### Standalone PHP example

```php
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\FilesystemLoader;

$Templates = new Environment(new FilesystemLoader(__DIR__ . '/templates'));
echo $Templates->Render('home.odyssey', ['title' => 'Hello']);
```

The API deliberately does **not** claim full Twig compatibility, macros, context-sensitive escaping, source compilation into PHP, a plugin marketplace or a sandbox for untrusted plugin code. All plugins/filters are trusted PHP callbacks. Only pass trusted data shapes to templates; never rely on a template engine as a security sandbox.

## Security

Values are HTML-escaped with `htmlspecialchars` by default. Do not use this escaping directly in JavaScript, CSS, URL or attribute subcontexts without additional context-aware encoding. `Markup` is for explicitly trusted HTML only. Limits protect include recursion and loops but cannot fully protect against arbitrary resource-intensive trusted filters. The template loader confines includes to a canonical root.

## Tests

The separate Ender QualityAssurance project runs dedicated PHPUnit 13 tests for this standalone package. `composer.json` has no non-PHP runtime requirements.

## Admin dashboard

A separate optional library, `galactic-shrine/odyssey-admin`, provides a read-only catalog display and no automatically exposed endpoint. It is not a requirement of the engine.

## Versioned plugin manifests (alpha.3)

Trusted application code registers a `PluginManifest` and filter closures separately. This example registers **no dynamic PHP from JSON**:

```php
use GalacticShrine\Odyssey\Plugin\PluginManifest;

$Manifest = PluginManifest::FromJson('{"name":"seo","version":"1.0.0","requires":{"php":"^8.4","odyssey":"^0.1"},"settings":{"prefix":{"type":"string","default":"GS"}}}');
$Env->Plugins()->RegisterManifest($Manifest, ['seo_title' => static fn (string $Text): string => $Text]);
$Env->Plugins()->Enable('seo');
$Env->Plugins()->Configure('seo', ['prefix' => 'GS']);
```

`VersionConstraint` supports a conservative subset of Composer constraints: `*`, exact numeric versions, `^`, `~`, comparisons and comma-separated AND. OR and prereleases are not supported in alpha.3. A plugin that needs more advanced constraints must be assessed during its trusted installation/deployment process. Dependencies must be registered first; enabling a plugin activates registered compatible dependencies atomically, and disabling an active dependency is rejected unless cascading was explicitly requested.

`PluginUpdateInspector` only analyzes trusted `PluginManifest` release metadata supplied by the host. It never accesses remote networks or installs upgrades. A later deployment workflow may integrate a signed catalog and a supervised Composer process outside of web requests.

The core `galactic-shrine/odyssey` package still has **no Twig/Symfony/Ender runtime dependencies**.
