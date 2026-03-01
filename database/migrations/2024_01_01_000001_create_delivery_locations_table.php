<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('delivery-tracker.tables.locations', 'delivery_locations');
        
        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trackable_id')->index(); // Can be any model ID
            $table->string('trackable_type')->index(); // Model class name
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->decimal('speed', 8, 2)->nullable(); // km/h
            $table->decimal('bearing', 5, 2)->nullable(); // degrees
            $table->string('status', 50)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();
            
            $table->index(['trackable_id', 'trackable_type', 'recorded_at']);
        });
    }

    public function down(): void
    {
        $tableName = config('delivery-tracker.tables.locations', 'delivery_locations');
        Schema::dropIfExists($tableName);
    }
};
