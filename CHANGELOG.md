# Changelog

All notable changes to this package are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] - 2026-12-25

### Added

- `behavior-diff init`, `scan`, `run` and `diff`: find the endpoints of a PHP application, generate requests for them, run them on two versions and report the differences.
- Discovery of file-based endpoints and their parameters (`$_GET`, `$_POST`, `$_REQUEST`, `filter_input()`).
- Console and HTML reports with severities; `--fail-on` sets the exit code for CI, `--noise` ignores what differs between two runs of the old version.
- `Discovery` and `Runner` contracts for framework adapters.
- CI: tests on PHP 7.4–8.4, syntax check on PHP 7.1 and 7.2.
- MIT license file.
