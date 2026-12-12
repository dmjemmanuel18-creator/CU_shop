<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreVerificationRequest extends Model
{
    use HasFactory;

    public const DOCUMENT_TYPES = [
        'student_id' => 'Student ID Card',
        'course_form' => 'Signed Course Registration Form',
        'admission_letter' => 'Admission Letter',
        'fee_receipt' => 'School Fees Receipt',
        'other' => 'Other Official Student Document',
    ];

    protected $fillable = [
        'store_id',
        'user_id',
        'method',
        'student_email',
        'verification_token_hash',
        'token_expires_at',
        'document_type',
        'document_path',
        'selfie_path',
        'matric_number',
        'status',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $hidden = [
        'verification_token_hash',
        'document_path',
        'selfie_path',
        'matric_number',
    ];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
