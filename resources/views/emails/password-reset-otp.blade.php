<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kode Reset Kata Sandi - APTIKA Tools</title>
</head>
<body style="margin:0;padding:0;background-color:#EEF2F7;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F172A;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#EEF2F7;padding:28px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #DCE4F0;box-shadow:0 8px 24px rgba(14,36,84,0.08);">
          <tr>
            <td style="height:4px;background:linear-gradient(90deg,#1B3B82 0%,#1B3B82 33.3%,#009B4D 33.3%,#009B4D 66.6%,#FACC15 66.6%,#FACC15 100%);"></td>
          </tr>
          <tr>
            <td style="background-color:#0E2454;padding:22px 28px;">
              <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#93C5FD;">
                Diskominfo Provinsi Jawa Barat
              </p>
              <h1 style="margin:6px 0 0;font-size:19px;font-weight:800;color:#FFFFFF;">
                Reset Kata Sandi APTIKA Tools
              </h1>
            </td>
          </tr>
          <tr>
            <td style="padding:26px 28px;">
              <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#1E293B;">
                Halo <strong>{{ $nama }}</strong>,
              </p>
              <p style="margin:0 0 18px;font-size:13.5px;line-height:1.65;color:#334155;">
                Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda (<strong>{{ $email }}</strong>). Masukkan kode verifikasi 6 digit di bawah ini pada halaman reset kata sandi:
              </p>

              <div style="background-color:#F8FAFC;border:1.5px dashed #1B3B82;border-radius:14px;padding:18px 20px;text-align:center;margin:0 0 18px;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#64748B;">
                  Kode Verifikasi Reset
                </p>
                <p style="margin:0;font-size:32px;font-weight:800;letter-spacing:0.28em;color:#0E2454;font-family:'Courier New',Courier,monospace;">
                  {{ $otp }}
                </p>
              </div>

              <p style="margin:0 0 10px;font-size:12.5px;line-height:1.6;color:#475569;">
                Kode ini berlaku selama <strong>{{ $expiresMinutes }} menit</strong> dan hanya dapat digunakan satu kali. Demi keamanan akun, jangan bagikan kode ini kepada siapa pun.
              </p>
              <p style="margin:0;font-size:12px;line-height:1.6;color:#64748B;">
                Jika Anda tidak merasa meminta pengaturan ulang kata sandi, abaikan email ini. Kata sandi Anda saat ini tetap aman.
              </p>
            </td>
          </tr>
          <tr>
            <td style="background-color:#F8FAFC;border-top:1px solid #E2E8F0;padding:14px 28px;text-align:center;">
              <p style="margin:0;font-size:11px;color:#64748B;">
                APTIKA Tools &bull; Dinas Komunikasi dan Informatika Provinsi Jawa Barat
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
