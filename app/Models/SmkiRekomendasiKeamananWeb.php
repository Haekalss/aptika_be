<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SmkiRekomendasiKeamananWeb extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'smki_rekomendasi_keamanan_webs';

    protected $fillable = [
        'no_dokumen',
        'no_revisi',
        'tanggal_berlaku',
        'nama_instansi',
        'nama_aplikasi',
        'pic',
        'jabatan',
        'tanggal_penilaian',
        'total_done',
        'total_not_done',
        'total_na',
        'compliance_score',
        'bidang_id',
        'user_id',
    ];

    protected $casts = [
        'tanggal_berlaku'   => 'date:Y-m-d',
        'tanggal_penilaian' => 'date:Y-m-d',
        'total_done'        => 'integer',
        'total_not_done'    => 'integer',
        'total_na'          => 'integer',
        'compliance_score'  => 'float',
    ];

    /**
     * Relasi ke rincian 75 butir checklist rekomendasi.
     */
    public function checklists()
    {
        return $this->hasMany(SmkiRekomendasiKeamananWebChecklist::class, 'rekomendasi_keamanan_web_id')
            ->orderBy('kategori_kode', 'asc')
            ->orderBy('nomor_butir', 'asc');
    }

    /**
     * Relasi ke bidang.
     */
    public function bidang()
    {
        return $this->belongsTo(Bidang::class, 'bidang_id');
    }

    /**
     * Relasi ke user pembuat / auditor.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Helper menghitung ulang statistik capaian dari checklists.
     */
    public function recalculateSummary(): void
    {
        $done = $this->checklists()->where('status', 'Done')->count();
        $notDone = $this->checklists()->where('status', 'Not Done')->count();
        $na = $this->checklists()->where('status', 'N/A')->count();

        $denominator = $done + $notDone;
        $score = $denominator > 0 ? round(($done / $denominator) * 100, 2) : 0.00;

        $this->updateQuietly([
            'total_done'       => $done,
            'total_not_done'   => $notDone,
            'total_na'         => $na,
            'compliance_score' => $score,
        ]);
    }
}

