# Adapter packaging

## Standalone Composer registration

Merge the generated composer.typo3-fractal.json fragment into the package Composer manifest. The extra.typo3-fractal.adapters object maps a stable bundle ID to one autoloadable zero-argument StandaloneAdapterFactoryInterface class.

Installed package metadata is read only from Composer's generated vendor/composer/installed.json. Normalization does not scan autoloaded classes or instantiate factories. Trusted fractal.yaml enables bundle IDs; HTTP data never does. After changing package metadata, run the normal Composer install/update or autoload refresh so installed metadata is regenerated.

## TYPO3 registration

TYPO3 13.4 and 14.x use private DI services. Import the generated specialist provider YAML from the package Configuration/Services.yaml, or use the extension-owned AsTypo3FractalAdapter attribute. Site Settings select stable IDs only—never classes or service names.

The project facade itself is not a specialist service and is not tagged. Register the facade's narrow asset/value/context/control/audit/export providers independently so standalone and TYPO3 use the same objects.

## Classic / non-Composer boundary

Prepared Classic artifacts contain Adapter API v1, the standalone factory contract, the shared registry, and required production dependencies in the extension's private autoloader. Classic does not have an installed-package Composer metadata catalog, so it cannot discover third-party standalone factories automatically.

Classic TYPO3 packages must register specialist providers explicitly through extension Configuration/Services.yaml or the attribute. Do not silently fall back to class scanning, global arrays, public container lookup, or HTTP-provided class names. If a package needs dependencies that are not prepared in the distributed artifact, Composer mode is required and the doctor manifest should report that limit.

Removing the generated scaffold/example files does not change Adapter API v1. Disabling the stable bundle ID restores convention mode without retaining a hidden provider.
