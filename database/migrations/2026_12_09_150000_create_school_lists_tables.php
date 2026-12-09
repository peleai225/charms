<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_lists', function (Blueprint $table) {
            $table->id();
            $table->string('school');
            $table->string('class_name');
            $table->string('school_year', 20)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'school']);
        });

        Schema::create('school_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['school_list_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_list_items');
        Schema::dropIfExists('school_lists');
    }
};
