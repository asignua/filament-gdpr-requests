<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $patron_id
 * @property string $body
 */
class PatronNote extends Model
{
    public $timestamps = false;

    protected $table = 'patron_notes';

    protected $guarded = [];
}
