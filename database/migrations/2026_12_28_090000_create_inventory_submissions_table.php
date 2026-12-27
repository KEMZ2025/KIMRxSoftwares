<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('branch_id');
            $table->uuid('token');
            $table->unsignedBigInteger('user_id');
            $table->string('operation', 32);
            $table->timestamp('created_at');
            $table->primary(['client_id', 'branch_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_submissions');
    }
};
