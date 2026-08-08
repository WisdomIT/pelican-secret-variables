<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which env names this plugin takes over, panel-wide.
 *
 * 🔴 This has to be its own table rather than being derived from stored secrets. A
 *    variable must be declared managed **before** any value exists — that declaration is
 *    what makes the interceptor divert the first write. Deriving the list from
 *    `secret_variables` would mean nothing is ever diverted, because nothing is stored
 *    until something is diverted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secret_managed_variables', function (Blueprint $table) {
            $table->id();
            $table->string('env_variable')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secret_managed_variables');
    }
};
