<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmkiRekomendasiKeamananWebChecklist extends Model
{
    use HasFactory;

    protected $table = 'smki_rekomendasi_keamanan_web_checklists';

    protected $fillable = [
        'rekomendasi_keamanan_web_id',
        'kategori_kode',
        'kategori_nama',
        'nomor_butir',
        'rekomendasi',
        'status',
        'evidence',
    ];

    protected $casts = [
        'nomor_butir' => 'integer',
    ];

    /**
     * Relasi ke Formulir Rekomendasi Keamanan Web induk.
     */
    public function formulir()
    {
        return $this->belongsTo(SmkiRekomendasiKeamananWeb::class, 'rekomendasi_keamanan_web_id');
    }
}

