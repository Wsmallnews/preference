<?php

declare(strict_types=1);

namespace Wsmallnews\Preference\Support;

use Illuminate\Database\Eloquent\Model;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;
use Wsmallnews\Support\Features\Site\SiteContext;

/**
 * Resolves the identifiable model behind a convenience relation key.
 * The package never requires user/member packages; a key is only resolved
 * when its convenience relation is actually used.
 */
final class ActorRegistry
{
    /** @var array<string, class-string<Model>> */
    private static array $actors = [];

    /** @param class-string<Model> $model */
    public static function register(string $key, string $model): void
    {
        if (! is_a($model, Model::class, true) || ! is_a($model, HasSnIdentifiable::class, true)) {
            throw new PreferenceException("Actor [{$key}] must be an Eloquent model implementing HasSnIdentifiable.");
        }

        self::$actors[$key] = $model;
    }

    /** @return class-string<Model> */
    public static function resolve(string $key): string
    {
        $model = self::$actors[$key]
            ?? Utils::getConfig("actor_models.{$key}")
            ?? self::currentAuthUserClass($key);

        if (! is_string($model) || ! class_exists($model)) {
            throw new PreferenceException("No identifiable model for [{$key}]. Install the matching package, set sn-preference.actor_models.{$key}, or call ActorRegistry::register().");
        }

        if (! is_a($model, HasSnIdentifiable::class, true)) {
            throw new PreferenceException("Actor [{$key}] model [{$model}] must implement HasSnIdentifiable.");
        }

        return $model;
    }

    /** @return class-string<Model>|null */
    private static function currentAuthUserClass(string $key): ?string
    {
        $context = app(SiteContext::class);

        if ($key !== $context->getAuthUserType()) {
            return null;
        }

        $user = $context->getAuthUser();

        return $user === null ? null : $user::class;
    }
}
