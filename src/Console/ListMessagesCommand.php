<?php

namespace TheCorps\LaravelCqrs\Console;

use Throwable;
use ReflectionClass;
use Illuminate\Console\Command;
use TheCorps\LaravelCqrs\Support\ClassFinder;
use TheCorps\LaravelCqrs\Pipeline\MetadataResolver;
use TheCorps\LaravelCqrs\Contracts\Interfaces\Queries\QueryInterface;
use TheCorps\LaravelCqrs\Contracts\Interfaces\Commands\CommandInterface;

/**
 * Lists every command and query of the application with its handler and
 * validator, and fails when one of them cannot be loaded or resolved.
 *
 * Useful in CI to catch a missing or misspelled handler before it reaches
 * production.
 */
class ListMessagesCommand extends Command
{
    /** @var string */
    protected $signature = 'cqrs:list
        {--path=* : Directories to scan, relative to the application root (default: app)}';

    /** @var string */
    protected $description = 'List CQRS commands and queries with their handlers, and check that each one resolves';

    public function handle(): int
    {
        $conventions = (bool) config('cqrs.conventions', true);
        $resolvers = [
            'Command' => [CommandInterface::class, MetadataResolver::forCommands($conventions)],
            'Query' => [QueryInterface::class, MetadataResolver::forQueries($conventions)],
        ];

        $directories = $this->directories();
        $missing = array_filter($directories, static fn(string $directory): bool => !is_dir($directory));

        if ($missing !== []) {
            foreach ($missing as $directory) {
                $this->components->error("[{$directory}] is not a directory.");
            }

            return self::FAILURE;
        }

        $rows = [];
        $errors = [];

        foreach (ClassFinder::locate($directories) as $class => $path) {
            $problem = $this->loadingProblem($class, $path);

            if ($problem !== null) {
                $type = $this->declaredType($class, $path);

                if ($type === null) {
                    $this->components->warn("Skipped a class that cannot be loaded. {$problem}");
                } else {
                    $rows[] = [$type, $class, '<fg=red>error</>', '-'];
                    $errors[] = $problem;
                }

                continue;
            }

            /** @var class-string $class */
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract()) {
                continue;
            }

            foreach ($resolvers as $type => [$interface, $resolver]) {
                if (!$reflection->implementsInterface($interface)) {
                    continue;
                }

                $message = $reflection->newInstanceWithoutConstructor();

                try {
                    $rows[] = [$type, $class, $resolver->getHandlerClass($message), $resolver->getValidatorClass($message) ?? '-'];
                } catch (Throwable $exception) {
                    $rows[] = [$type, $class, '<fg=red>error</>', '-'];
                    $errors[] = $exception->getMessage();
                }
            }
        }

        if ($rows === []) {
            $this->components->info('No commands or queries found.');

            return self::SUCCESS;
        }

        $this->table(['Type', 'Class', 'Handler', 'Validator'], $rows);

        foreach ($errors as $error) {
            $this->components->error($error);
        }

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Loads a class and returns why it cannot be loaded, or null when it can.
     */
    private function loadingProblem(string $class, string $path): ?string
    {
        try {
            return class_exists($class) ? null : "[{$class}] declared in [{$path}] is not found by the autoloader.";
        } catch (Throwable $exception) {
            return "[{$class}] declared in [{$path}]: {$exception->getMessage()}";
        }
    }

    /**
     * Reads from the source whether a class that cannot be loaded declares itself
     * a command or a query. Returns null when it declares neither.
     */
    private function declaredType(string $class, string $path): ?string
    {
        $code = (string) file_get_contents($path);
        $declaration = '/\bclass\s+' . preg_quote(class_basename($class), '/') . '\b[^{]*\bimplements\b[^{]*\b(Command|Query)Interface\b/';

        return preg_match($declaration, $code, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * @return list<string>
     */
    private function directories(): array
    {
        $paths = array_values(array_filter(
            (array) $this->option('path'),
            static fn(mixed $path): bool => is_string($path) && $path !== '',
        ));

        if ($paths === []) {
            return [app_path()];
        }

        return array_map(fn(string $path): string => $this->laravel->basePath($path), $paths);
    }
}
