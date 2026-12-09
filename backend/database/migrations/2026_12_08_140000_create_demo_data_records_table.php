<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_data_records', function (Blueprint $table): void {
            $table->id();
            $table->string('seed_key')->unique();
            $table->string('table_name', 64);
            $table->string('record_id', 64);
            $table->timestamps();
            $table->index(['table_name', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_data_records');
    }
};
