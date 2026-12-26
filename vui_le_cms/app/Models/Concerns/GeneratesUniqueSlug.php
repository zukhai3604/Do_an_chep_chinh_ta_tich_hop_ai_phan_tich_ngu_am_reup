<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

trait GeneratesUniqueSlug
{
    protected static function bootGeneratesUniqueSlug(): void
    {
        static::saving(function (self $model) {
            if (! filled($model->name)) {
                return;
            }

            if ($model->exists && ! $model->isDirty('name')) {
                return;
            }

            $model->slug = static::makeUniqueSlug(
                (string) $model->name,
                $model->exists ? (string) $model->getKey() : null,
            );
        });
    }

    protected static function makeUniqueSlug(string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'item';
        }

        $slug = $base;
        $suffix = 2;

        while (static::query()
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }
}
