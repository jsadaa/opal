# Stability

Opal is in **v0.x** under [Semantic Versioning](https://semver.org/spec/v2.0.0.html#spec-item-4): the public API may change in any minor release. Every breaking change is documented in the [CHANGELOG](../CHANGELOG.md).

## Why v0

The library has a working test suite but has not been exercised in enough real-world contexts to lock the API. v0 leaves room to:

- surface bugs in less-traveled code paths,
- discover use cases that are not yet covered,
- refine names, signatures, and error variants based on usage feedback,
- improve ergonomics where the API resists rather than helps.

Each minor release may include breaking changes — that is the v0 contract.

## v1.0

v0.x is a maturation period, not a permanent state. v1.0 will mark API stability — subsequent breaking changes will then require a major version bump.

## Using Opal during v0

- Pin to an exact version (`opal/opal-std:0.1.0`) rather than a caret range. Opal is not on Packagist yet: see the [installation steps](../README.md#installation).
- Read the [CHANGELOG](../CHANGELOG.md) before upgrading.
- Report rough edges — bugs, missing use cases, awkward APIs — on [GitHub Issues](https://github.com/jsadaa/opal/issues). That feedback is what drives the path to v1.0.
