<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TaskHandover extends Model
{
    use HasFactory;

    protected $fillable = [
        'task_id',
        'from_user_id',
        'to_user_id',
        'handed_over_by',
        'reason',
        'progress_percentage',
        'notes',
        'attachment_path',
        'attachment_name',
        'status',
    ];

    protected $appends = ['attachment_url'];

    protected function casts(): array
    {
        return ['progress_percentage' => 'integer'];
    }

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    public function fromUser()
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser()
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function handedOverBy()
    {
        return $this->belongsTo(User::class, 'handed_over_by');
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        if (! $this->attachment_path) {
            return null;
        }

        return url(Storage::disk('public')->url($this->attachment_path));
    }
}
