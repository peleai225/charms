<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('author')->nullable()->after('barcode')->index();
            $table->string('publisher')->nullable()->after('author')->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['author']);
            $table->dropIndex(['publisher']);
            $table->dropColumn(['author', 'publisher']);
        });
    }
};
