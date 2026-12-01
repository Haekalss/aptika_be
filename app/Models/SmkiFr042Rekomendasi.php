<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SmkiFr042Rekomendasi extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'smki_fr042_rekomendasis';

    protected $fillable = [
        'no_dokumen',
        'no_revisi',
        'tanggal_terbit',
        'aplikasi_id',
        'nama_instansi',
        'nama_aplikasi',
        'pic',
        'jabatan',
        'tanggal_penilaian',
        'status',
        'total_items',
        'items_done',
        'items_not_done',
        'items_na',
        'compliance_rate',
        'bidang_id',
        'user_id',
    ];

    protected $casts = [
        'tanggal_terbit'    => 'date:Y-m-d',
        'tanggal_penilaian' => 'date:Y-m-d',
        'total_items'       => 'integer',
        'items_done'        => 'integer',
        'items_not_done'    => 'integer',
        'items_na'          => 'integer',
        'compliance_rate'   => 'float',
    ];

    public function items()
    {
        return $this->hasMany(SmkiFr042RekomendasiItem::class, 'fr042_id')
            ->orderBy('urutan', 'asc');
    }

    public function aplikasi()
    {
        return $this->belongsTo(AsetSistemInformasi::class, 'aplikasi_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
