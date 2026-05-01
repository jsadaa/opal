# Contributing to Opal

Thank you for your interest in contributing to Opal.

## Requirements

- PHP 8.3+
- Required extensions: `mbstring`, `intl`
- Optional extensions:
  - `iconv` — required for `Str::forceUtf8()` encoding conversion
  - `posix` — required for the Process module (signal handling)
  - `pcntl` — required for the Process module (process control)
- Composer

## Setup

```bash
git clone https://github.com/jsadaa/opal.git
cd opal
composer install
```

## Development workflow

### Full check (code style + static analysis + tests)

```bash
make check
```

### Individual tools

```bash
# Unit tests
make test

# Code style check (dry-run)
make pretty

# Code style auto-fix
make pretty-fix

# Static analysis (Psalm level 1 + taint analysis)
make static
```

### Code standards

- Classes should be `final readonly` and immutable when possible. Exceptions apply for types that manage handles or mutable resources (e.g. process descriptors, streams).
- Use `Result<T, E>` for fallible operations instead of exceptions
- Use `Option<T>` instead of nullable returns
- All public methods must have Psalm-compatible PHPDoc annotations (`@template`, `@param`, `@return`)
- Generic templates: `T`, `K`, `V`, `E` are reserved for class-level generics ; method-local templates use `U`, `R`, etc.
- Exceptions live in a sibling `Exception/` folder per functional unit (one folder per multi-class module like `Filesystem/Exception/`, or per single-type module like `Result/Exception/`, `Type/Str/Exception/`).
- Exception messages: short literal for programmer errors (`'Cannot call unwrap() on None'`), include the offending value for validation errors (`sprintf('File not found: %s', $path)`).
- Psalm level 1 must pass with zero errors
- PHP-CS-Fixer must pass

### Test conventions

- Tests are organized under `tests/` mirroring the `src/` structure
- Separate `Unit/` and `Functional/` directories where applicable
- Use PHPUnit 12 with `extends TestCase`
- Test method naming: `testMethodNameBehavior`
- IO tests run each call in a subprocess to capture STDOUT/STDERR; coverage tools may report 0% on `Opal\Io\IO` despite full functional coverage.

## Submitting changes

1. Create a feature branch from `main` (or fork the repository if you don't have write access)
2. Write tests for your changes
3. Ensure `make check` passes
4. Submit a pull request with a clear description

## Reporting issues

Use [GitHub Issues](https://github.com/jsadaa/opal/issues) to report bugs or request features.

## License

By contributing, you agree that your contributions will be licensed under the [MIT License](LICENSE).
