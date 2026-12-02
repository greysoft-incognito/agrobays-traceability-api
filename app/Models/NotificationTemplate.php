<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin's wording for one message in config/messages.php. A null field uses the default.
 *
 * @property int $id
 * @property string $key
 * @property string|null $subject
 * @property string|null $body Markdown
 * @property string|null $sms
 * @property int|null $updated_by
 * @property Carbon $updated_at
 */
class NotificationTemplate extends Model
{
    protected $fillable = ['key', 'subject', 'body', 'sms', 'updated_by'];
}
