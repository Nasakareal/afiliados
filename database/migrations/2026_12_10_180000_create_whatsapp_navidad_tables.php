<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('whatsapp_navidad_envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creado_por')->constrained('users')->cascadeOnDelete();
            $table->string('audiencia', 40);
            $table->string('filtro', 100)->nullable();
            $table->string('plantilla', 150);
            $table->string('idioma', 20);
            $table->string('estatus', 30)->default('preparando')->index();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('enviados')->default(0);
            $table->unsignedInteger('fallidos')->default(0);
            $table->timestamp('iniciado_en')->nullable();
            $table->timestamp('finalizado_en')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_navidad_destinatarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envio_id')->constrained('whatsapp_navidad_envios')->cascadeOnDelete();
            $table->foreignId('afiliado_id')->nullable()->constrained('afiliados')->nullOnDelete();
            $table->string('nombre', 200);
            $table->string('telefono', 20);
            $table->string('estatus', 20)->default('pendiente')->index();
            $table->string('meta_message_id', 255)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('enviado_en')->nullable();
            $table->timestamps();
            $table->unique(['envio_id', 'telefono']);
        });

        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_navidad_destinatarios');
        Schema::dropIfExists('whatsapp_navidad_envios');
    }
};
