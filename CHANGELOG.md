# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-02-25

### Added

- **Core types**: `Option<T>`, `Result<T, E>`, `Unit`, `Pair<A, B>`
- **Primitives**: `Integer`, `Double`, `Str`, `Char` with immutable, type-safe wrappers
- **Collections**: `Sequence<T>`, `Map<K, V>`, `Set<T>` with functional operations
- **Modules**: `FileSystem`, `Path`, `Process`, `IO`, `Json`, `Time` (SystemTime, Duration)
- Psalm level 1 static analysis with generics
- PHPUnit 12 test suite

### Notes

This is the initial v0 release. The API is not yet stable and may change in future versions.
