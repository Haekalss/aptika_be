<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmkiDaftarKriptografiItem extends Model
{
    use HasFactory;

    protected $table = 'smki_daftar_kriptografi_items';

    protected $fillable = [
        'daftar_kriptografi_id',
        'urutan',
        'enkripsi',
        'tempat_diterapkan',
        'algoritma_enkripsi',
        'key_management',
        'pemegang_kunci',
        'penerbit',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function daftar()
    {
        return $this->belongsTo(SmkiDaftarKriptografi::class, 'daftar_kriptografi_id');
    }
}
