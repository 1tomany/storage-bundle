# storage-bundle

## Project overview

storage-bundle is a Symfony bundle to upload, download, and delete files with remote storage services. It supports Amazon S3 and S3 compatible services like Cloudflare R2, and has a mock client for testing.

This is a library used by other applications. Changes to the interfaces, configuration options, service tags, and exceptions can break them.

## Commands

Use the commands below to analyze the codebase before and after making changes to it.

| Task                         | Command         |
| ---------------------------- | --------------- |
| Fix, lint, analyze, and test | `composer flat` |
| Fix code styles              | `composer fix`  |
| Run static analysis          | `composer stan` |
| Run automated tests          | `composer test` |

## Structure

| Path                      | Purpose                                                      |
| ------------------------- | ------------------------------------------------------------ |
| `src/StorageBundle.php`   | Configuration options and service definitions                |
| `src/StorageClient.php`   | Facade applications use through `StorageClientInterface`     |
| `src/Contract`            | Interfaces for the facade, clients, and exceptions           |
| `src/Bridge`              | Client implementations, organized by vendor                  |
| `src/Resource`            | Vendor registry and the objects returned by clients          |
| `src/DependencyInjection` | Compiler passes                                              |

### Architecture

`StorageClient` has a property for each type of resource, and `$files` is currently the only one. When it's created, it asks the `Registry` for the client that belongs to the vendor in the `onetomany_storage.vendor` option. The `Registry` uses a service locator, so only the client for that vendor is created.

- Vendor specific code, including types from vendor SDKs, belongs in `src/Bridge/<Vendor>` and must not be exposed by the interfaces in `src/Contract`.
- Every client must validate the local path and remote key with the methods in `AbstractFileClient` so that all vendors behave the same.
- Catch exceptions from vendor SDKs and rethrow them as an exception that implements `ExceptionInterface`, with the original exception as the previous one.
- Services are not autowired or autoconfigured. Define them, their arguments, and their tags in `StorageBundle::loadExtension()`.
- Attributes like `#[AutoconfigureTag]` have no effect on the interfaces in this bundle because Symfony only reads them from classes loaded by the application. Use `registerForAutoconfiguration()` in `StorageBundle::build()` instead.

### Adding a vendor

1. Create `src/Bridge/<Vendor>/FileClient.php` and extend `AbstractFileClient`.
2. Register it in `StorageBundle::loadExtension()` with the `onetomany.storage.file_client` tag and a lowercase `vendor` attribute. If it depends on an optional package, only register it when the vendor is selected or is an environment variable, like the Amazon client.
3. Add a `<vendor>_client` section to `StorageBundle::configure()`.
4. Add any SDK it needs to `require-dev` and `suggest` in `composer.json`, not `require`.
5. Update `README.md`.

## Code

- Write a comment only for what the code can't say, such as a reason, a reference to a spec or a non-obvious constraint. Don't narrate the code. Docblock comments for static analysis or serialization are fine, however.
- Fix a bug by writing a test that reproduces it first.
- Keep the diff to what the task needs: no unrelated renames, reformatting or refactoring.

## Static analysis

We use PHPStan as our static analysis tool and aim for 100% compliance on the `max` setting.

## Automated tests

We use PHPUnit for our automated testing. We never aim for 100% test coverage, however, having unit tests for easily testable components is nice.

Tests mirror the structure of `src`. Each test class has two groups: `UnitTests`, followed by the name of the module being tested, like `BridgeTests`. Tests must never make a network request. Use the `MockHandler` class from the AWS SDK to test the Amazon client.

## Changelog

Add any change that affects applications using this bundle to `CHANGELOG.md` under the version it will be released in.

## Commits

Do not commit any change to Git, that will be handled by the developer.
