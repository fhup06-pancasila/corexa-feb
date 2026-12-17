<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CertificateTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'path',
    ];

    /**
     * Get the exams that use this template.
     */
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }
}

