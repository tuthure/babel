<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bibliotheque_id')->constrained('bibliotheques')->cascadeOnDelete();
            $table->text('hexagone'); // jusqu'à 3004 caractères
            $table->unsignedTinyInteger('mur'); // 1 à 4
            $table->unsignedTinyInteger('etagere'); // 1 à 5
            $table->unsignedTinyInteger('volume'); // 1 à 32
            $table->unsignedSmallInteger('page')->nullable(); // 1 à 410, null si livre entier
            $table->string('empreinte', 64); // SHA-256 de l'adresse canonique
            $table->string('empreinte_livre', 64); // SHA-256 de l'adresse sans la page
            $table->foreignId('texte_banni_id')->nullable()->constrained('textes_bannis')->nullOnDelete();
            $table->timestamps();

            // Règle 2 : unicité sur (bibliotheque_id, empreinte)
            $table->unique(['bibliotheque_id', 'empreinte']);
            // Règle 3 : index sur empreinte_livre pour retrouver les pages d'un livre
            $table->index('empreinte_livre');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adresses');
    }
};
