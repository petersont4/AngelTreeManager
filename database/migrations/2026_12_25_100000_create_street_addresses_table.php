<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The addresses that can be suggested. Filled by php artisan app:load-addresses.
        Schema::create('street_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('number'); // Lower case, such as 12b or 12 1/2.
            $table->string('street');
            $table->string('city');
            $table->string('state');
            $table->string('zip');
            $table->text('words'); // What can be typed to find it, see App\Models\StreetAddress.

            $table->unique(['number', 'street', 'city', 'state', 'zip']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('street_addresses');
    }
};
