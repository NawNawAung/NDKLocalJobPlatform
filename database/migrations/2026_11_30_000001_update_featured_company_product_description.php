<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_DESCRIPTION = 'Show a clearly labelled sponsored company card in the home page spotlight. Set the price and activate it from Admin → Advertising before employers can order it.';
    private const NEW_DESCRIPTION = 'Promote your company profile in the homepage spotlight with a clearly labelled sponsored card.';

    public function up(): void
    {
        DB::table('billing_products')
            ->where('slug', 'featured-company-7-days')
            ->where('description', self::OLD_DESCRIPTION)
            ->update(['description' => self::NEW_DESCRIPTION]);
    }

    public function down(): void
    {
        DB::table('billing_products')
            ->where('slug', 'featured-company-7-days')
            ->where('description', self::NEW_DESCRIPTION)
            ->update(['description' => self::OLD_DESCRIPTION]);
    }
};
