# Positive and negative contract tests

Use only the public traits listed in the [Adapter SDK](../adapters/README.md).
A positive suite compiles a descriptor/bundle/preset twice, compares canonical
serialization, verifies declared API/package/TYPO3 versions, and exercises the
provider with a synthetic `AdapterContext`.

Every integration also needs negative cases:

- two singleton providers for one kind fail as an explicit conflict;
- a missing capability leaves the provider unavailable with remediation;
- a root outside the declared package, a symlink escape, or broad root without
  confirmation fails before discovery;
- an undeclared/non-local origin fails preview policy;
- unknown fields, non-serializable values, secrets, absolute paths, and
  unbounded text fail schema or redaction assertions.

`AdapterBundleTestTrait`, `PresetTestTrait`, and
`FilesystemBoundaryTestTrait` cover these contracts.
