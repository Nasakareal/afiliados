<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappNavidadDestinatario extends Model
{
    protected $table = 'whatsapp_navidad_destinatarios';

    protected $fillable = [
        'envio_id', 'afiliado_id', 'nombre', 'telefono', 'estatus',
        'meta_message_id', 'error', 'enviado_en',
    ];

    protected $casts = ['enviado_en' => 'datetime'];

    public function envio()
    {
        return $this->belongsTo(WhatsappNavidadEnvio::class, 'envio_id');
    }
}
