<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SmkiKerentananWeb extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'smki_kerentanan_webs';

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
        'kota',
        'tanggal_pengesahan',
        'nama_penilai',
        'nip_penilai',
        'jabatan_penilai',
        'total_items',
        'items_done',
        'items_not_done',
        'items_na',
        'compliance_rate',
        'bidang_id',
        'user_id',
    ];

    protected $casts = [
        'tanggal_terbit'     => 'date:Y-m-d',
        'tanggal_penilaian'  => 'date:Y-m-d',
        'tanggal_pengesahan' => 'date:Y-m-d',
        'total_items'        => 'integer',
        'items_done'         => 'integer',
        'items_not_done'     => 'integer',
        'items_na'           => 'integer',
        'compliance_rate'    => 'float',
    ];

    /**
     * Relasi ke item checklist kerentanan aplikasi web.
     */
    public function items()
    {
        return $this->hasMany(SmkiKerentananWebItem::class, 'kerentanan_web_id')
            ->orderBy('urutan', 'asc');
    }

    /**
     * Relasi opsional ke master Aset Sistem Informasi (FR-036).
     */
    public function aplikasi()
    {
        return $this->belongsTo(AsetSistemInformasi::class, 'aplikasi_id');
    }

    /**
     * Relasi ke Bidang (multi-tenancy).
     */
    public function bidang()
    {
        return $this->belongsTo(Bidang::class, 'bidang_id');
    }

    /**
     * Relasi ke User pembuat/pengelola.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
