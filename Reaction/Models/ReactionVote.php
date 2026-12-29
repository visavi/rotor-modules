<?php

declare(strict_types=1);

namespace Modules\Reaction\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ReactionVote
 *
 * @property int             $id
 * @property string          $relate_type
 * @property int             $relate_id
 * @property int             $reaction_id
 * @property int             $user_id
 * @property int             $price
 * @property CarbonImmutable $created_at
 */
class ReactionVote extends Model
{
    /**
     * The name of the "updated at" column.
     */
    public const ?string UPDATED_AT = null;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];
}
