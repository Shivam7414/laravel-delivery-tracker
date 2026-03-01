<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('delivery-tracker.tables.api_logs', 'delivery_api_logs');
        
        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('service', 50); // google_maps, etc.
            $table->string('endpoint', 50); // distancematrix, etc.
            $table->boolean('success')->default(true);
            $table->integer('response_time_ms')->nullable();
            $table->string('error_status', 50)->nullable();
            $table->decimal('cost', 10, 6)->default(0); // Track API costs
            $table->timestamp('created_at');
            
            $table->index(['service', 'created_at']);
            $table->index(['success', 'created_at']);
        });
    }

    public function down(): void
    {
        $tableName = config('delivery-tracker.tables.api_logs', 'delivery_api_logs');
        Schema::dropIfExists($tableName);
    }
};
