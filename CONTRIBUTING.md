# Contributing to Opal

## Requirements

- PHP 8.6 or later, with `mbstring` and `intl`.
- `pcntl` for `Process::kill()` and process timeouts.
- `posix` to run the test suite.
- Composer.

## Setup

```bash
git clone https://github.com/jsadaa/opal.git
cd opal
composer install
```

## Checks

| Command           | Runs                                               |
| ----------------- | -------------------------------------------------- |
| `make check`      | All of the below. Must pass before a pull request. |
| `make test`       | PHPUnit.                                           |
| `make pretty`     | PHP-CS-Fixer, dry run.                             |
| `make pretty-fix` | PHP-CS-Fixer, fixing the files.                    |
| `make static`     | Psalm level 1, with taint analysis.                |

## Code standards

- Classes are `final readonly` and immutable, except the types that own an OS resource or handle (files, process descriptors, streams).
- `Result<T, E>` for operations that can fail, `Option<T>` instead of a nullable return.
- PHPDoc on public methods carries the Psalm types the native signature cannot express (`@template`, generics, `int<0, max>`, callable signatures). Add a sentence only for what the signature does not say: behavior at the bounds, cost, side effects, a non-obvious choice. PHP-CS-Fixer removes the tags that repeat the native type.
- Generic names: `T`, `K`, `V`, `E` at class level; `U`, `R`… at method level.
- Exceptions live in an `Exception/` folder next to their unit: one per multi-class module (`Filesystem/Exception/`), one per single-type module (`Result/Exception/`, `Type/Str/Exception/`).
- Exception messages: a short literal for a programming error (`'Cannot call unwrap() on None'`), the offending value for a validation error (`sprintf('File not found: %s', $path)`).
- Psalm level 1 and PHP-CS-Fixer pass with no error.

## Tests

- `tests/` mirrors `src/`, split into `Unit/` and `Functional/`.
- PHPUnit 12, `extends TestCase`, methods named `testMethodNameBehavior`.
- `IO` tests run each call in a subprocess to capture STDOUT and STDERR, so coverage tools may report 0% on `Opal\Io\IO`.

## Pull requests

1. Branch from `main`, or fork the repository if you cannot push to it.
2. Add tests for your change.
3. Make sure `make check` passes.
4. Open a pull request that says what changes and why.

Report bugs and request features on [GitHub Issues](https://github.com/jsadaa/opal/issues).

By contributing, you agree that your contributions are licensed under the [MIT License](LICENSE).
