<?php

namespace TheCorps\LaravelCqrs\Support;

use ReflectionClass;

/**
 * Reads class attributes, looking at the class first and then at its parents.
 *
 * Results are cached statically for the lifetime of the process.
 */
final class AttributeReader
{
    /** @var array<string, object|null> */
    private static array $cache = [];

    /**
     * Returns the first instance of the attribute declared on the class or its parents.
     *
     * @template T of object
     *
     * @param object|class-string $class          The object or class name to inspect.
     * @param class-string<T>     $attributeClass The attribute to look for.
     *
     * @return T|null
     */
    public static function first(object|string $class, string $attributeClass): ?object
    {
        return self::nearest($class, [$attributeClass]);
    }

    /**
     * Returns whichever of the given attributes is declared closest to the class.
     *
     * The class itself is searched first, then each parent in turn. When one class
     * declares several of the attributes, the order of the list decides.
     *
     * @template T of object
     *
     * @param object|class-string   $class            The object or class name to inspect.
     * @param list<class-string<T>> $attributeClasses The attributes to look for, in order of precedence.
     *
     * @return T|null
     */
    public static function nearest(object|string $class, array $attributeClasses): ?object
    {
        $className = is_object($class) ? $class::class : $class;
        $key = $className . '|' . implode('|', $attributeClasses);

        if (!array_key_exists($key, self::$cache)) {
            self::$cache[$key] = self::find($className, $attributeClasses);
        }

        /** @var T|null */
        return self::$cache[$key];
    }

    /**
     * Clears the attribute cache.
     */
    public static function flushCache(): void
    {
        self::$cache = [];
    }

    /**
     * @template T of object
     *
     * @param class-string          $className
     * @param list<class-string<T>> $attributeClasses
     *
     * @return T|null
     */
    private static function find(string $className, array $attributeClasses): ?object
    {
        for ($reflection = new ReflectionClass($className); $reflection !== false; $reflection = $reflection->getParentClass()) {
            foreach ($attributeClasses as $attributeClass) {
                $attributes = $reflection->getAttributes($attributeClass);

                if ($attributes !== []) {
                    return $attributes[0]->newInstance();
                }
            }
        }

        return null;
    }
}
