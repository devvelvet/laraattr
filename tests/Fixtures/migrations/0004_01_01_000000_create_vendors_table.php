<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('vendor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id');
            $table->string('bio');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_profiles');
        Schema::dropIfExists('vendors');
    }
};
