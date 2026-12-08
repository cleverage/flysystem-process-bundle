Upgrade Guide
=============

## v4.0

### PHP, Symfony and ProcessBundle versions

PHP 8.2 and Symfony 6.4 are no longer supported: upgrade to PHP 8.3 or later, to Symfony 7.4 or 8.x, to
`cleverage/process-bundle` 6 (see its `UPGRADE.md`) and to `league/flysystem-bundle` 3.5 or later before installing
v4.0 (Composer keeps the bundle on v3 otherwise).

### Removal of the code deprecated in 3.x

The deprecations of 3.x are removed: fix the `Since cleverage/flysystem-process-bundle 3.x` notices of your logs before
upgrading.

#### Configuration key

A key under `cleverage_flysystem_process` is rejected (it was ignored with a deprecation since 3.3): `cache:clear` fails
with `Unrecognized option "foo" under "cleverage_flysystem_process"`. The bundle has no configuration: remove the key
(`cleverage_flysystem_process: ~` is still accepted).

#### Tasks and service container

The tasks are private services and their former ids are removed (deprecated aliases since 3.3):

| Removed service id                              | Class             | Code                     |
|-------------------------------------------------|-------------------|--------------------------|
| `cleverage_flysystem_process.task.file_fetch`   | `FileFetchTask`   | `flysystem_file_fetch`   |
| `cleverage_flysystem_process.task.list_content` | `ListContentTask` | `flysystem_list_content` |
| `cleverage_flysystem_process.task.remove_file`  | `RemoveFileTask`  | `flysystem_remove_file`  |

Reference them by their code in the processes (`task: flysystem_file_fetch`). `$container->get(FileFetchTask::class)`
fails: use dependency injection, or in a functional test the test container (`static::getContainer()->get()`).

#### Final classes

`FileFetchTask`, `ListContentTask`, `RemoveFileTask` and `CleverAgeFlysystemProcessBundle` are `final` (`@final since
3.3`): a class extending one of them fails with `Class ... cannot extend final class ...`, and PHPUnit can no longer
create a mock or a stub of them. Write your own task (extending `AbstractConfigurableTask`) instead, and build the real
tasks in your tests.

## v3.3

Unless stated otherwise, the deprecations below trigger a notice (`Since cleverage/flysystem-process-bundle 3.3: ...`)
and will be removed in 4.0.

### Dependencies

- `cleverage/process-bundle` `^5.4` is required: follow its
  [upgrade guide](https://github.com/cleverage/process-bundle/blob/main/UPGRADE.md#v54).
- `league/flysystem-bundle` `^3.2` is required (was `^3.0`).

### Configuration key

The configuration key of the bundle is `cleverage_flysystem_process`: `clever_age_flysystem_process` is no longer
recognized. The bundle has no configuration, so remove the key: configuring one under `cleverage_flysystem_process` is
deprecated (the keys were ignored), it will be rejected in 4.0.

### Task codes and service ids

Reference the tasks by their code instead of their service:

```yaml
tasks:
    fetch:
        # Before (deprecated)
        service: '@CleverAge\FlysystemProcessBundle\Task\FileFetchTask'
        # After
        task: flysystem_file_fetch
```

| Former service id (deprecated alias)            | Class             | Code                     |
|-------------------------------------------------|-------------------|--------------------------|
| `cleverage_flysystem_process.task.file_fetch`   | `FileFetchTask`   | `flysystem_file_fetch`   |
| `cleverage_flysystem_process.task.list_content` | `ListContentTask` | `flysystem_list_content` |
| `cleverage_flysystem_process.task.remove_file`  | `RemoveFileTask`  | `flysystem_remove_file`  |

The service id of the tasks is their class name. Fetching them from the service container (`$container->get()`) is
deprecated: they will be private in 4.0.

### Final classes

`FileFetchTask`, `ListContentTask`, `RemoveFileTask` and `CleverAgeFlysystemProcessBundle` are marked `@final`, they
will be `final` in 4.0 (extending them triggers a deprecation with the Symfony `DebugClassLoader`).
`CleverAgeFlysystemProcessExtension` is `@internal`.

### Exceptions

The bundle throws exceptions implementing `ProcessExceptionInterface` of the process bundle, extending the SPL
exceptions thrown before: existing `catch` blocks keep working.

## v3.0

### PHP, Symfony and ProcessBundle versions

PHP 8.1 and Symfony 7.3 are no longer supported: upgrade to PHP 8.2 or later, to Symfony 6.4, 7.4 or 8.x and to
`cleverage/process-bundle` 5 (see its `UPGRADE.md`) before installing v3.0 (Composer keeps the bundle on v2
otherwise). There is no other change for the applications.
