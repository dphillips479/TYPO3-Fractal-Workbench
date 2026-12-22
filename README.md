# TYPO3 Fractal Workbench

[Play Klangwerk](https://dphillips479.github.io/TYPO3-Fractal-Workbench/) · [Open the style guide](https://dphillips479.github.io/TYPO3-Fractal-Workbench/workbench.html?component=klangwerk.sequencer) · [Inspect a base component](https://dphillips479.github.io/TYPO3-Fractal-Workbench/workbench.html?component=atom.button)

TYPO3 Fractal turns Fluid templates into a browsable component library.
Inspect a component in isolation, compare scenarios, resize its viewport
and examine the rendered HTML, styles, CSS variables and context.

Klangwerk is a playable example. Build a loop, open the sequencer in the
workbench and choose the chord scenario. Use “Im Studio testen” to play
that pattern or “Studio öffnen” to return to your loop in the same tab.
Playback starts only on request. The studio temporarily uses session storage
for the round trip. All sound is synthesized in the browser.

## Source layout

- [Standalone](standalone/) contains the Fluid renderer, HTTP workbench,
  command-line tools, contracts and [manual](standalone/docs/README.md).
- [TYPO3 extension](typo3/) provides the backend integration and read-only
  frontend preview. See the [installation guide](typo3/Documentation/Installation/Index.rst).
- [Integrations](integrations/COMPATIBILITY.md) contains six optional TYPO3 presets.
- [Base templates](Build/Fixtures/ComponentLibrary/) and [Klangwerk](Build/Demo/)
  provide the sample content and static build. The 100 entries include variants.

This is a preview source distribution. It includes the product code and
the inputs needed to rebuild the demo. Separate development infrastructure,
internal test suites, release automation and registry packages are outside
this distribution.

## Build the static demo

Use PHP 8.3 CLI with DOM, mbstring and intl, Composer 2 and a fresh checkout.
The example uses a new output directory. Run from the repository root.

```sh
git clone https://github.com/dphillips479/TYPO3-Fractal-Workbench.git
cd TYPO3-Fractal-Workbench
composer --working-dir=standalone install --no-dev --no-plugins --no-scripts --prefer-dist --no-interaction
composer --working-dir=standalone validate --strict
php -d memory_limit=512M Build/Demo/Hosting/build.php build-site
diff -qr docs build-site
php -S 127.0.0.1:8080 -t build-site
```

Open [the local studio](http://127.0.0.1:8080/) and stop the server with Ctrl+C.
Use a new output name for another build. The generator creates a temporary
sibling directory for Fluid templates and scenario inputs. Only the files in
the output directory belong to the site.

GitHub Pages serves [docs](docs/) under the project prefix. The build uses
the actual Standalone workbench with an embedded read-only snapshot provider.
It pre-renders 107 states across 92 base and eight Klangwerk entries. The
instrument is live. Component previews are inert. Search, filters, scenario
selection, navigation and inspection run locally. Changing Fluid arguments
freely, saving scenarios and exporting from a running backend require
[a local installation](standalone/README.md). Never expose a development
server as the public demo.

## Licenses and notices

The [Standalone license](standalone/LICENSE) is MIT. The [TYPO3 extension
license](typo3/LICENSE) is GPL-2.0-or-later. The optional integrations declare
GPL-2.0-or-later in their own manifests. See the individual package notices
and the [dependency lock file](standalone/composer.lock) for authors and
dependency licenses. These package terms do not grant a blanket license for
the repository or the demo content.

[Contributing](CONTRIBUTING.md) · [Security](SECURITY.md)
