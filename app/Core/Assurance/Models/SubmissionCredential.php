<?php

namespace App\Core\Assurance\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A workspace's own account with a filing pathway, such as its TRACES web service key.
 * Secrets are encrypted with APP_KEY and never returned by the API.
 *
 * @property string $pathway
 * @property string $environment
 * @property array<string, string> $secrets
 */
class SubmissionCredential extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['pathway', 'environment', 'secrets', 'updated_by'];

    protected $hidden = ['secrets'];

    protected function casts(): array
    {
        return [
            'secrets' => 'encrypted:array',
        ];
    }
}
