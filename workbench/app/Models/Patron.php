<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A subject keyed by a UUID (HasUuids), whatever the key type of the users.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 */
class Patron extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'patrons';

    protected $guarded = [];
}
