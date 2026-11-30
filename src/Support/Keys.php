<?php

declare(strict_types=1);

namespace Asignua\FilamentGdprRequests\Support;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Primary keys of host models (subjects, staff): integers, UUIDs, ULIDs or any other string. They are stored and
 * compared as text; only an integer key is ever turned into an int.
 */
final class Keys
{
    /**
     * The model is keyed by an integer (`$keyType` = int / integer).
     */
    public static function isInteger(Model $model): bool
    {
        return in_array($model->getKeyType(), ['int', 'integer'], true);
    }

    /**
     * `uuid` for a model whose key HasUuids generates, `ulid` for HasUlids, else null.
     */
    public static function format(Model $model): ?string
    {
        if (self::isInteger($model) || !in_array($model->getKeyName(), $model->uniqueIds(), true)) {
            return null;
        }

        $traits = class_uses_recursive($model);

        return match (true) {
            in_array(HasUlids::class, $traits, true) => 'ulid',
            in_array(HasUuids::class, $traits, true) => 'uuid',
            default => null,
        };
    }

    /**
     * Whether a key from outside can be a key of this model at all: a UUID / ULID model gets a well-formed one only,
     * so a stray string never reaches a typed column (Postgres would fail the whole transaction over it).
     */
    public static function fits(Model $model, string $id): bool
    {
        return match (self::format($model)) {
            'uuid' => Str::isUuid($id),
            'ulid' => Str::isUlid($id),
            default => true,
        };
    }
}
