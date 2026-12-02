# AGENTS

## Coding rules

- Do NOT use `esc_html()`, `esc_attr()`, `esc_url()`, `esc_html__()`, `esc_attr__()`, or `__()` anywhere. Keep `esc_*()` only when the parameter can be insecure (for example, user-submitted values rendered into HTML or saved into an option).
- No FQCN in templates — use `use` imports for all class references.
- `AdminOptions::get()` has no `$default` parameter — falls back to `self::defaults()`. Only accepts a `$key` string.
- Services must be accessed via full semantic names: `scheduleService()`, `locutorService()`, `embyService()` — no short aliases.
- `EmbyService` must always be obtained via `Theme::getInstance()->embyService()`, never via `new EmbyService()`.
- All PHP files use `declare(strict_types=1)`.
- `final` classes for non-abstract implementations.
- No nullable state: do not declare nullable properties (e.g. `private ?array $memo = null;`) or use null-safe operators (`?->`) for internal values. Properties must hold real values from the start (e.g. `private array $memo = [];` + an explicit `bool` flag when "not fetched yet" needs to be distinguished from "fetched, empty"). Scope: applies to new code and to the vinyls gallery shortcode/service — existing nullable usages in the rest of the project are NOT being refactored for now.
- Identifiers are always `camelCase`, never `snake_case`: variables, arguments, parameters, properties and method names (e.g. `$newInstance`, `$oldInstance`, `$parentId`). Exceptions: class names (`PascalCase`), constants (`UPPER_SNAKE`, e.g. `OPTION_NAME`) and external data keys/strings dictated by third parties (`WP_Query` args, Customizer option keys, Emby fields, HTML `data-*`), which keep their required format. Methods of our own classes must always be `camelCase()`, including callbacks registered with WordPress hooks.
