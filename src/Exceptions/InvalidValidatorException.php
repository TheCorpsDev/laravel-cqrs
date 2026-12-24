<?php

namespace TheCorps\LaravelCqrs\Exceptions;

/**
 * Thrown when the validator declared for a command or query cannot be used.
 */
final class InvalidValidatorException extends CqrsException
{
    public static function classNotFound(object $message, string $validatorClass): self
    {
        return new self(sprintf(
            'The validator [%s] declared on [%s] does not exist.',
            $validatorClass,
            $message::class,
        ));
    }

    public static function missingMethod(object $message, string $validatorClass): self
    {
        return new self(sprintf(
            'The validator [%s] declared on [%s] has no validate() method.',
            $validatorClass,
            $message::class,
        ));
    }

    public static function missingInterface(object $message, string $validatorClass, string $interface): self
    {
        return new self(sprintf(
            'The class [%s] is named like the validator of [%s] and has a validate() method, but does not implement %s. Implement the interface, or rename the class if it is not a CQRS validator.',
            $validatorClass,
            $message::class,
            $interface,
        ));
    }
}
