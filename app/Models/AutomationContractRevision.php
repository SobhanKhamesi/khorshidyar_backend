<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * نسخه‌ی امضا شده‌ی بایگانی شده‌ی یک قرارداد (قرارداد اصلی یا یکی از اصلاحیه‌ها)
 * که با باز شدن اصلاحیه‌ی بعدی، همراه با امضای مشتری دست‌نخورده نگه داشته می‌شود.
 */
class AutomationContractRevision extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'contract_id', 'revision', 'snapshot', 'amendment_reason', 'approved_by', 'approved_at',
        'signer_name', 'signature', 'signer_ip', 'signed_at', 'archived_by',
    ];

    protected $casts = [
        'revision' => 'integer',
        'snapshot' => 'array',
        'approved_at' => 'datetime',
        'signed_at' => 'datetime',
    ];

    protected $hidden = ['signature', 'snapshot'];

    public function contract()
    {
        return $this->belongsTo(AutomationContract::class, 'contract_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function archiver()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }
}
