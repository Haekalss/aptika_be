<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmkiFr042RekomendasiItem extends Model
{
    use HasFactory;

    protected $table = 'smki_fr042_rekomendasi_items';

    protected $fillable = [
        'fr042_id',
        'kode_kategori',
        'nama_kategori',
        'no_item',
        'urutan',
        'rekomendasi',
        'checklist_penerapan',
        'evidence',
    ];

    protected $casts = [
        'no_item' => 'integer',
        'urutan'  => 'integer',
    ];

    public function rekomendasiInduk()
    {
        return $this->belongsTo(SmkiFr042Rekomendasi::class, 'fr042_id');
    }
}
