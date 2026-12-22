..  _installation:

============
Installation
============

Requirements
============

* TYPO3 13.4 LTS or TYPO3 14.3
* PHP 8.2 or newer; Composer enforces the selected dependency requirements
* Composer for the recommended installation
* A readable Fluid component directory in a project or site package

Composer installation
=====================

The monorepo is not itself a Composer package. For a local source installation,
add both package directories to the consuming TYPO3 project's existing
``composer.json`` repositories. Merge these entries; retain its other settings.
Adapt the two paths to your checkout (inside containers use their mounted paths):

..  code-block:: json

    {
      "repositories": [
        {
          "type": "path",
          "url": "../TYPO3-Fractal/standalone",
          "options": {
            "symlink": true,
            "versions": {"dphillips/typo3-fractal": "1.2.0"}
          }
        },
        {
          "type": "path",
          "url": "../TYPO3-Fractal/typo3",
          "options": {
            "symlink": true,
            "versions": {"dphillips/typo3-fractal-typo3": "1.2.0"}
          }
        }
      ]
    }

Both repositories are necessary because the TYPO3 extension requires the neutral
runtime. The explicit versions let Composer resolve ``^1.2`` from a feature
checkout without changing the consumer's minimum stability. Use source paths
only for development; the linked checkout must remain available.

From the TYPO3 project root, install the extension:

..  code-block:: bash

    composer require dphillips/typo3-fractal-typo3

A Packagist installation uses the same command after both split packages have
been published. Publication was not available at the 2026-09-05 integration audit;
this manual does not imply it. Until then use the local repositories above or
the prepared Classic archive below.

Composer-mode TYPO3 installations activate required extensions automatically.
Complete the extension setup and database comparison:

..  code-block:: bash

    vendor/bin/typo3 extension:setup

You can alternatively open :guilabel:`Admin Tools > Maintenance`, run
:guilabel:`Analyze database`, and apply the proposed schema changes. TYPO3
Fractal currently creates no custom database tables, but this step also verifies
the complete installation.

Clear caches after installation:

..  code-block:: bash

    vendor/bin/typo3 cache:flush

Add :guilabel:`TYPO3 Fractal` as a dependency in your site's Set configuration,
either in :guilabel:`Site Management > Sites` or in ``config.yaml``:

..  code-block:: yaml

    dependencies:
      - dphillips/typo3-fractal

The Set supplies the component-root setting and the optional frontend preview
TypoScript. Continue with :ref:`configuration` to select the component directory.

TER or Classic-mode installation
================================

#. Use the release archive built for TER. Do not upload a GitHub source archive:
   the TER artifact includes the generated Classic-mode autoloader for the
   standalone runtime dependency.
#. Upload that prepared archive through :guilabel:`Admin Tools > Extensions`.
   Download by extension key ``typo3_fractal`` is available only after TER
   publication; a locally built archive does not constitute publication.
#. Activate the extension if the installation does not activate it automatically.
#. Run :guilabel:`Analyze database` and then :guilabel:`Flush cache`.
#. Add the :guilabel:`TYPO3 Fractal` Site Set to the target site.
#. Continue with :ref:`configuration` before opening the module.

Verify the installation
=======================

After configuration, sign in as a backend user with module access. On TYPO3
13.4, open :guilabel:`Web > TYPO3 Fractal`; on TYPO3 14, open
:guilabel:`Content > TYPO3 Fractal`. The component list should show the templates
from the configured root.
