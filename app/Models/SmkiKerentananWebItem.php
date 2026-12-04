<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmkiKerentananWebItem extends Model
{
    use HasFactory;

    protected $table = 'smki_kerentanan_web_items';

    protected $fillable = [
        'kerentanan_web_id',
        'no_kategori',
        'jenis_kerentanan',
        'sub_kategori',
        'urutan',
        'status_checkbox',
        'aktivitas',
        'keterangan',
    ];

    protected $casts = [
        'no_kategori' => 'integer',
        'urutan'      => 'integer',
    ];

    /**
     * Relasi ke dokumen penilaian kerentanan induk.
     */
    public function assessment()
    {
        return $this->belongsTo(SmkiKerentananWeb::class, 'kerentanan_web_id');
    }
}
