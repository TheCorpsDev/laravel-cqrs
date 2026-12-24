<?php

namespace TheCorps\LaravelCqrs\Tests\Feature;

use Throwable;
use DomainException;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\Test;
use TheCorps\LaravelCqrs\Bus\CommandBus;
use TheCorps\LaravelCqrs\Tests\Fixtures\EchoCommand;
use TheCorps\LaravelCqrs\Tests\Fixtures\FailingCommand;
use TheCorps\LaravelCqrs\Tests\Fixtures\SignUpCommand;
use TheCorps\LaravelCqrs\Tests\Fixtures\NestedDeadlockCommand;
use TheCorps\LaravelCqrs\Tests\TestCase;

final class LoggingBehaviorTest extends TestCase
{
    #[Test]
    public function it_logs_dispatch_and_completion_with_class_and_duration(): void
    {
        $this->app->make(CommandBus::class)->dispatch(new EchoCommand());

        $this->assertSame([
            'DEBUG [CQRS] EchoCommand dispatched',
            'DEBUG [CQRS] EchoCommand completed',
        ], $this->logMessages());

        [$dispatched, $completed] = $this->logs->getRecords();

        $this->assertSame(['class' => EchoCommand::class], $dispatched->context);
        $this->assertSame(EchoCommand::class, $completed->context['class']);
        $this->assertIsFloat($completed->context['duration_ms']);
    }

    #[Test]
    public function it_logs_failures_and_rethrows_the_exception(): void
    {
        try {
            $this->app->make(CommandBus::class)->dispatch(new FailingCommand());
            $this->fail('A DomainException was expected.');
        } catch (DomainException $exception) {
            $this->assertSame('Boom.', $exception->getMessage());
        }

        $this->assertSame([
            'DEBUG [CQRS] FailingCommand dispatched',
            'WARNING [CQRS] FailingCommand failed',
        ], $this->logMessages());

        $failed = $this->logs->getRecords()[1];

        $this->assertSame(FailingCommand::class, $failed->context['class']);
        $this->assertSame(DomainException::class, $failed->context['exception']);
        $this->assertSame('Boom.', $failed->context['error']);
        $this->assertIsFloat($failed->context['duration_ms']);
    }

    #[Test]
    public function the_levels_are_configurable(): void
    {
        config([
            'cqrs.logging.level' => 'info',
            'cqrs.logging.failure_level' => 'error',
        ]);

        $bus = $this->app->make(CommandBus::class);
        $bus->dispatch(new EchoCommand());

        try {
            $bus->dispatch(new FailingCommand());
        } catch (DomainException) {
        }

        $this->assertSame([
            'INFO [CQRS] EchoCommand dispatched',
            'INFO [CQRS] EchoCommand completed',
            'INFO [CQRS] FailingCommand dispatched',
            'ERROR [CQRS] FailingCommand failed',
        ], $this->logMessages());
    }

    #[Test]
    public function database_errors_are_logged_without_the_values_of_the_query(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->string('email')->unique();
            $table->string('password');
        });

        $bus = $this->app->make(CommandBus::class);
        $bus->dispatch(new SignUpCommand('jane@example.com', 'first-secret'));

        try {
            $bus->dispatch(new SignUpCommand('jane@example.com', 'second-secret'));
            $this->fail('A QueryException was expected.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('second-secret', $exception->getMessage());
        }

        $records = $this->logs->getRecords();
        $failed = end($records);

        $this->assertNotFalse($failed);
        $this->assertSame(
            'SQLSTATE[23000] (Connection: testing, SQL: insert into "accounts" ("email", "password") values (?, ?))',
            $failed->context['error'],
        );
        $this->assertStringNotContainsString('jane@example.com', (string) json_encode($failed->context));
        $this->assertStringNotContainsString('second-secret', (string) json_encode($failed->context));
    }

    #[Test]
    public function an_exception_repeating_a_database_error_is_logged_without_its_values(): void
    {
        try {
            $this->app->make(CommandBus::class)->dispatch(new NestedDeadlockCommand('nested-secret'));
            $this->fail('A DeadlockException was expected.');
        } catch (Throwable $exception) {
            $this->assertInstanceOf(DeadlockException::class, $exception);
            $this->assertStringContainsString('nested-secret', $exception->getMessage());
        }

        $records = $this->logs->getRecords();
        $failed = end($records);

        $this->assertNotFalse($failed);
        $this->assertSame(DeadlockException::class, $failed->context['exception']);
        $this->assertSame(
            'SQLSTATE[0] (Connection: testing, SQL: update accounts set password = ?)',
            $failed->context['error'],
        );
    }
}
