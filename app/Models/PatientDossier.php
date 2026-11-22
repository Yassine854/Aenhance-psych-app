<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientDossier extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['content' => 'encrypted:array', 'signed_at' => 'datetime', 'current_revision_id' => 'integer'];

    public function isCurrentRevision(object $revision): bool
    {
        return $this->current_revision_id === null
            ? (int) $revision->version === (int) $this->version
            : (int) $revision->id === $this->current_revision_id;
    }
}
