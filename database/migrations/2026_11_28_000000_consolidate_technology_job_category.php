<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consolidate an overlapping legacy category without deleting either jobs
     * or the source category record. The inactive record remains available
     * for audit history and can be reviewed by an administrator.
     */
    public function up(): void
    {
        if (! Schema::hasTable('job_categories') || ! Schema::hasTable('job_listings')) {
            return;
        }

        $legacy = DB::table('job_categories')->whereRaw('LOWER(name) = ?', ['technology'])->first();
        $canonical = DB::table('job_categories')->whereRaw('LOWER(name) = ?', ['technology & software'])->first();

        if (! $legacy || ! $canonical) {
            return;
        }

        DB::table('job_listings')
            ->where(function ($query) use ($legacy) {
                $query->where('category_id', $legacy->id)
                    ->orWhereRaw('LOWER(category) = ?', ['technology']);
            })
            ->update([
                'category_id' => $canonical->id,
                'category' => $canonical->name,
                'updated_at' => now(),
            ]);

        DB::table('job_categories')->where('id', $legacy->id)->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('job_categories')) {
            DB::table('job_categories')
                ->whereRaw('LOWER(name) = ?', ['technology'])
                ->update(['is_active' => true, 'updated_at' => now()]);
        }
    }
};
