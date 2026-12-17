<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Portal Peserta Magang - APTIKA Tools</title>
</head>
<body style="margin:0;padding:0;background-color:#EEF2F7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F172A;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#EEF2F7;padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#FFFFFF;border-radius:18px;overflow:hidden;border:1px solid #DCE4F0;">
                    <!-- Tri-Color Bar -->
                    <tr>
                        <td>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td width="33.33%" height="4" style="background-color:#0099DA;"></td>
                                    <td width="33.33%" height="4" style="background-color:#009B4C;"></td>
                                    <td width="33.34%" height="4" style="background-color:#FACC15;"></td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Header -->
                    <tr>
                        <td style="background-color:#0E2454;padding:24px 28px;color:#FFFFFF;">
                            <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#93C5FD;">
                                Diskominfo Provinsi Jawa Barat
                            </p>
                            <h1 style="margin:6px 0 0 0;font-size:20px;font-weight:800;line-height:1.3;color:#FFFFFF;">
                                Akun Portal Peserta Magang Aktif
                            </h1>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:26px 28px;">
                            <p style="margin:0 0 14px 0;font-size:14px;line-height:1.6;color:#334155;">
                                Halo <strong style="color:#0E2454;">{{ $nama }}</strong>,
                            </p>
                            <p style="margin:0 0 18px 0;font-size:14px;line-height:1.6;color:#334155;">
                                Pendaftaran magang Anda pada <strong>{{ $bidangName }}</strong> ({{ $namaKampus }}) telah berhasil dicatat. Gunakan kredensial berikut untuk masuk ke <strong>Portal Peserta Magang</strong> guna mencetak dan mengunggah dokumen NDA, mengunggah berkas DPMPT, serta mengunduh sertifikat selesai magang:
                            </p>

                            <!-- Credentials Box -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F8FAFC;border:1px solid #CBD5E1;border-radius:12px;margin-bottom:20px;">
                                <tr>
                                    <td style="padding:16px 18px;">
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td style="padding-bottom:10px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:#64748B;">
                                                    Email Login
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding-bottom:14px;font-size:15px;font-weight:700;color:#0E2454;word-break:break-all;">
                                                    {{ $email }}
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="border-top:1px solid #E2E8F0;padding-top:12px;padding-bottom:6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:#64748B;">
                                                    Kata Sandi Sementara
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <span style="display:inline-block;background-color:#0E2454;color:#FACC15;font-family:'Courier New',Courier,monospace;font-size:18px;font-weight:800;letter-spacing:0.12em;padding:8px 14px;border-radius:8px;">
                                                        {{ $password }}
                                                    </span>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- Period Summary -->
                            <p style="margin:0 0 20px 0;font-size:13px;line-height:1.6;color:#475569;">
                                <strong>Periode Magang:</strong> {{ $periode }}
                            </p>

                            <!-- CTA Button -->
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin-bottom:20px;">
                                <tr>
                                    <td style="border-radius:10px;background-color:#0E2454;">
                                        <a href="{{ $portalUrl }}" target="_blank" style="display:inline-block;padding:12px 22px;font-size:13px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:10px;">
                                            Masuk ke Portal Peserta Magang
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0;font-size:12px;line-height:1.6;color:#64748B;background-color:#FEF3C7;border:1px solid #FDE68A;border-radius:10px;padding:12px 14px;color:#92400E;">
                                <strong>Keamanan Akun:</strong> Demi keamanan, segera ganti kata sandi sementara Anda melalui menu <strong>Data Pendaftaran &gt; Ubah Kata Sandi</strong> setelah berhasil masuk ke portal.
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#F8FAFC;border-top:1px solid #E2E8F0;padding:16px 28px;text-align:center;">
                            <p style="margin:0;font-size:11px;color:#64748B;">
                                Email ini dikirim otomatis oleh sistem <strong>APTIKA Tools</strong> · Bidang Aplikasi Informatika, Diskominfo Provinsi Jawa Barat.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
