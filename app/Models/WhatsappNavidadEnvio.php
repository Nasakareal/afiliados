<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappNavidadEnvio extends Model
{
    protected $table = 'whatsapp_navidad_envios';

    protected $fillable = [
        'creado_por', 'audiencia', 'filtro', 'plantilla', 'idioma', 'estatus',
        'total', 'enviados', 'fallidos', 'iniciado_en', 'finalizado_en',
    ];

    protected $casts = [
        'iniciado_en' => 'datetime',
        'finalizado_en' => 'datetime',
    ];

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function destinatarios()
    {
        return $this->hasMany(WhatsappNavidadDestinatario::class, 'envio_id');
    }
}
