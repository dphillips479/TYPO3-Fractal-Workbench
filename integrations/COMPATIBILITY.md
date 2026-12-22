# Optional integration compatibility matrix

All packages are independently versioned at 1.2.0, require PHP 8.2 or newer,
support TYPO3 13.4 and 14, and depend only on public TYPO3/Fractal contracts.
The two core packages do not require any package in this directory.

| Package | Preset | TYPO3 13.4 | TYPO3 14 | Boundary |
| --- | --- | --- | --- | --- |
| Component Collections | `typo3.component-collections` | yes | yes | Explicit paths and Fluid namespaces only |
| Content Blocks | `typo3.content-blocks` | yes | yes | Synthetic empty Content Area; no TCA/SQL/records |
| AssetCollector | `typo3.asset-collector` | yes | yes | Public native renderer collection only |
| Vite/Praetorius | `typo3.vite` | yes | yes | Manifest declaration; no build commands |
| Import Maps | `typo3.import-maps` | yes | yes | Public native registrations; no backend privilege |
| FAL fixtures | `typo3.fal-fixtures` | yes | yes | Package-local metadata; no FAL records/storage |
