<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per (server, env variable) that is held here instead of in `server_variables`.
 *
 * ⚠ The value lives **only** here. `server_variables.variable_value` is deliberately left
 *   blank for a managed variable — leaving a copy there would defeat the whole plugin, and
 *   the startup form reads from that column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secret_variables', function (Blueprint $table) {
            $table->id();

            $table->unsignedInteger('server_id');
            // The env name rather than a variable id: eggs get re-imported and their
            // variable rows are replaced, which would orphan an id. The name survives.
            $table->string('env_variable');

            // Encrypted with the panel's APP_KEY. Long enough for a ciphertext, not a
            // password — encryption inflates, and the payload is base64 JSON.
            $table->text('value')->nullable();

            // Who last set it, for the audit trail. Nullable: a user can be deleted.
            $table->unsignedInteger('set_by')->nullable();

            $table->timestamps();

            $table->unique(['server_id', 'env_variable']);

            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('set_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secret_variables');
    }
};
