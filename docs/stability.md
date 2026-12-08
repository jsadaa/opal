# Stability

Opal is in **v0.x** under [Semantic Versioning](https://semver.org/spec/v2.0.0.html#spec-item-4): the public API may change in any minor release. The [CHANGELOG](../CHANGELOG.md) lists every breaking change.

## Why v0

The test suite passes, but the library has not run in enough real projects to lock the API. v0 leaves room to:

- find bugs in less-used code paths;
- find use cases that are not covered yet;
- adjust names, signatures and error types from feedback;
- fix APIs that get in the way.

Any minor release may break the API: that is the v0 contract.

## v1.0

v0.x is a period of maturation, not a permanent state. v1.0 will lock the API; after it, a breaking change will need a major version.

## Using Opal during v0

- Pin an exact version (`opal/opal-std:0.1.0`), not a caret range. Opal is not on Packagist yet: see the [installation steps](../README.md#installation).
- Read the [CHANGELOG](../CHANGELOG.md) before upgrading.
- Report bugs, missing use cases and awkward APIs on [GitHub Issues](https://github.com/jsadaa/opal/issues). That feedback drives the road to v1.0.
