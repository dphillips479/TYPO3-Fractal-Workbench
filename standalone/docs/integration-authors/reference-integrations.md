# Executable reference integrations

Use these complete shipped references rather than copying internal code:

1. Declarative preset: `integrations/component-collections/` contains package
   metadata, `preset.json`, `Services.yaml`, and a typed preset class. The CI
   validator parses its schema and resolves it against a synthetic root.
2. Specialist provider: `integrations/content-blocks/Classes/SyntheticContentAreaValueProvider.php`
   implements the public value-provider contract with synthetic, non-persisted
   data and private TYPO3 attribute registration.
