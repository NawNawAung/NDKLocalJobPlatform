<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversation_applications')) {
            Schema::create('conversation_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->index('conversation_id');
            });
        }

        if (Schema::hasColumn('conversations', 'application_id')) {
            foreach (DB::table('conversations')->whereNotNull('application_id')->get(['id', 'application_id', 'created_at', 'updated_at']) as $conversation) {
                DB::table('conversation_applications')->insertOrIgnore([
                    'conversation_id' => $conversation->id,
                    'application_id' => $conversation->application_id,
                    'created_at' => $conversation->created_at,
                    'updated_at' => $conversation->updated_at,
                ]);
            }
        }

        $participantGroups = DB::table('conversation_participants')
            ->orderBy('conversation_id')
            ->get(['conversation_id', 'user_id'])
            ->groupBy('conversation_id')
            ->map(fn ($participants) => $participants->pluck('user_id')->sort()->values()->all());

        $conversationGroups = [];
        foreach (DB::table('conversations')->orderBy('id')->get(['id', 'updated_at']) as $conversation) {
            $participants = $participantGroups->get($conversation->id, []);
            if (count($participants) !== 2) {
                continue;
            }

            $key = implode(':', $participants);
            $conversationGroups[$key]['ids'][] = $conversation->id;
            $conversationGroups[$key]['updated_at'][] = $conversation->updated_at;
        }

        foreach ($conversationGroups as $group) {
            if (count($group['ids']) < 2) {
                continue;
            }

            $canonicalId = array_shift($group['ids']);
            $latestUpdatedAt = max($group['updated_at']);
            $duplicateIds = $group['ids'];

            DB::table('messages')->whereIn('conversation_id', $duplicateIds)->update(['conversation_id' => $canonicalId]);
            DB::table('notifications')->whereIn('conversation_id', $duplicateIds)->update(['conversation_id' => $canonicalId]);
            DB::table('conversation_applications')->whereIn('conversation_id', $duplicateIds)->update(['conversation_id' => $canonicalId]);
            DB::table('conversations')->where('id', $canonicalId)->update(['updated_at' => $latestUpdatedAt]);
            DB::table('conversations')->whereIn('id', $duplicateIds)->delete();
        }

        if (Schema::hasColumn('conversations', 'application_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropForeign(['application_id']);
                $table->dropUnique(['application_id']);
                $table->dropColumn('application_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('application_id')->nullable()->unique()->constrained()->cascadeOnDelete();
        });

        foreach (DB::table('conversation_applications')->orderBy('application_id')->get(['conversation_id', 'application_id']) as $application) {
            DB::table('conversations')
                ->where('id', $application->conversation_id)
                ->whereNull('application_id')
                ->update(['application_id' => $application->application_id]);
        }

        Schema::dropIfExists('conversation_applications');
    }
};
