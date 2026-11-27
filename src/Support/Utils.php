<?php

declare(strict_types=1);

namespace Wsmallnews\Preference\Support;

use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Preference;

/** Configuration access for the preference package. */
class Utils
{
    /**
     * @param  string|null  $name  Configuration key (dot notation)
     * @param  mixed  $default  Default value if not found
     */
    public static function getConfig(?string $name = null, mixed $default = null): mixed
    {
        $config = config('sn-preference');

        return $name ? (data_get($config, $name) ?? $default) : $config;
    }

    /**
     * Get model class by name.
     *
     * @param  string  $name  Model name (e.g. 'preference')
     * @param  bool  $shouldException  Whether to throw exception if not found
     *
     * @throws PreferenceException
     */
    public static function getModel(string $name, bool $shouldException = true): ?string
    {
        $model = self::getConfig('models')[$name] ?? null;

        if (blank($model) && $shouldException) {
            throw new PreferenceException("Model {$name} not found.");
        }

        return $model;
    }

    /**
     * @return class-string<Preference>
     *
     * @throws PreferenceException
     */
    public static function getPreferenceModel(): string
    {
        $model = self::getModel('preference');

        if (! is_string($model) || ! class_exists($model)) {
            throw new PreferenceException('sn-preference.models.preference must be an existing class.');
        }

        if ($model !== Preference::class && ! is_subclass_of($model, Preference::class)) {
            throw new PreferenceException('sn-preference.models.preference must extend ' . Preference::class . '.');
        }

        return $model;
    }

    /** Get file directory path with optional type and date. */
    public static function getFileDirectory(?string $type = null): string
    {
        return self::getConfig('file_directory', 'sn/preference/') . ($type ? $type . '/' : '') . date('Ymd');
    }
}
