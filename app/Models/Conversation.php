<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Conversation extends Model
{
    protected $fillable = ['created_by'];

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')->withPivot(['id', 'joined_at'])->withTimestamps();
    }

    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class, 'conversation_applications')->withTimestamps()->orderBy('applications.id');
    }

    public function participantRecords(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participants()->whereKey($user->id)->exists();
    }

    public static function forApplication(Application $application, User $candidate, User $employer, User $createdBy): self
    {
        return DB::transaction(function () use ($application, $candidate, $employer, $createdBy) {
            $participantIds = collect([$candidate->id, $employer->id])->sort()->values();
            User::query()->whereKey($participantIds)->orderBy('id')->lockForUpdate()->get(['id']);

            $conversation = self::query()
                ->whereHas('participants', fn ($query) => $query->whereKey($candidate->id))
                ->whereHas('participants', fn ($query) => $query->whereKey($employer->id))
                ->has('participants', '=', 2)
                ->orderBy('id')
                ->first();

            if (! $conversation) {
                $conversation = self::create(['created_by' => $createdBy->id]);
            }

            $conversation->participants()->syncWithoutDetaching([$candidate->id, $employer->id]);
            $conversation->applications()->syncWithoutDetaching([$application->id]);

            return $conversation;
        });
    }
}
