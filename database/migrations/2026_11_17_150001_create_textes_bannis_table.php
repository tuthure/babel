<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('textes_bannis', function (Blueprint $table) {
            $table->id();
            $table->string('texte', 3200);
            $table->string('empreinte', 64)->unique(); // SHA-256 du texte normalisé
            $table->text('motif')->nullable();
            $table->foreignId('origine_id')->constrained('bibliotheques')->cascadeOnDelete();
            $table->string('statut', 20)->default('propose'); // propose | applique | rejete
            $table->timestamp('decide_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('textes_bannis');
    }
};
