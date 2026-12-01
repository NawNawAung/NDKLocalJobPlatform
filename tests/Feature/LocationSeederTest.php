<?php

namespace Tests\Feature;

use Database\Seeders\MyanmarLocationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LocationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_seeder_keeps_townships_without_featured_cities_table(): void
    {
        $this->seed(MyanmarLocationsSeeder::class);

        $this->assertDatabaseHas('regions', ['name' => 'Yangon']);
        $this->assertDatabaseHas('townships', ['name' => 'Kyauktada', 'is_featured' => true]);
        $this->assertFalse(Schema::hasTable('featured_cities'));
    }
}
