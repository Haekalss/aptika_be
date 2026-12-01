<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SmkiDaftarKriptografi extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'smki_daftar_kriptografis';

    protected $fillable = [
        'no_dokumen',
        'kategori_dokumen',
        'versi',
        'tanggal_berlaku_efektif',
        'terakhir_update',
        'disusun_oleh',
        'diperiksa_oleh',
        'status',
        'bidang_id',
        'user_id',
    ];

    protected $casts = [
        'tanggal_berlaku_efektif' => 'date:Y-m-d',
        'terakhir_update'         => 'date:Y-m-d',
    ];

    public function items()
    {
        return $this->hasMany(SmkiDaftarKriptografiItem::class, 'daftar_kriptografi_id')
            ->orderBy('urutan', 'asc');
    }

    public function bidang()
    {
        return $this->belongsTo(Bidang::class, 'bidang_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
