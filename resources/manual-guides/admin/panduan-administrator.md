---
title: Panduan Administrator
description: Kelola akun, konfigurasi layanan, Template Form, dan data operasional sesuai izin administrator Anda.
eyebrow: ADMINISTRASI
icon: heroicon-o-cog-6-tooth
order: 50
roles: ["super_admin", "admin", "superuser", "administrator"]
---

## Periksa akses administrasi

1. Masuk dengan akun administrasi yang ditugaskan untuk pekerjaan Anda.
2. Periksa menu **Settings**, **Ticketing**, **Aset Management**, dan **Renewal** yang tersedia.
3. Tentukan data atau konfigurasi yang akan Anda ubah.
4. Periksa data yang sudah ada sebelum menambahkan data baru.

**Hasil:** Anda mengetahui cakupan pekerjaan dan menu yang dapat digunakan oleh akun Anda.

> **Tips:** Akses pengaturan mengikuti permission akun. Jika menu yang diperlukan tidak muncul, minta super admin memeriksa izin yang sesuai sebelum melanjutkan.

**Mengapa daftar tiket admin tidak sama dengan super admin?** Super admin dapat melihat seluruh tiket, sedangkan akun staf lainnya tetap mengikuti aturan tim, penugasan, dan helper.

## Kelola akun pengguna

1. Buka **Settings → Users** jika akun Anda memiliki izin pengelolaan pengguna.
2. Cari akun berdasarkan **Nama** atau **Email** untuk memastikan belum ada akun yang sama.
3. Buka formulir penambahan atau perubahan akun yang diperlukan.
4. Isi **Nama**, **Email**, **Jabatan**, **Unit**, dan **No. HP** sesuai data yang berlaku.
5. Pilih **Roles** sesuai tugas pengguna.
6. Periksa opsi **Aktif**, lalu simpan formulir.

![Form akun pengguna dengan pengaturan Aktif dan Roles](01-user-form.png)

**Hasil:** Akun dan peran pengguna tersimpan sesuai konfigurasi yang Anda tetapkan.

> **Perhatian:** Pada pembuatan akun, **Password** wajib diisi. Pada perubahan akun, gunakan **Password Baru** hanya bila kata sandi memang perlu diganti. Berikan role sesuai kebutuhan pekerjaan pengguna.

## Siapkan kategori tiket

1. Buka **Ticketing → Kategori Tiket**.
2. Klik **Tambah Kategori** untuk menambahkan kategori baru.
3. Isi **Nama Kategori** yang mudah dikenali, misalnya **Email**, **Software**, **Hardware**, atau **Lainnya**.
4. Isi **Deskripsi** untuk menjelaskan masalah atau pekerjaan yang termasuk dalam kategori tersebut.
5. Tentukan **Tim Penanganan** agar tiket diarahkan kepada tim yang tepat.
6. Periksa **Aktif**, **Khusus IT**, dan **Butuh Persetujuan?** sesuai aturan layanan yang berlaku. Aktifkan **Khusus IT** bila kategori hanya boleh dipilih tim IT.
7. Simpan kategori, lalu periksa kembali nama dan pengaturannya pada daftar **Kategori Tiket**.

**Hasil:** Kategori layanan tersedia sesuai nama, status aktif, tim, dan pengaturan persetujuannya.

> **Tips:** Gunakan satu nama yang jelas untuk setiap kategori. Nonaktifkan **Aktif** bila kategori tidak lagi digunakan pada tiket baru; riwayat kategori pada tiket lama tetap dapat dibaca.

**Di mana mengatur kategori khusus IT?** Buka **Kategori Tiket**, lalu **Tambah Kategori** atau **Edit** kategori yang sudah ada. Aktifkan **Khusus IT** dan simpan. Kategori tersebut tidak muncul pada pilihan kategori pengguna biasa.

## Atur lapisan dan kewenangan tim

1. Buka **Settings → Ticket Layers**.
2. Periksa **Nama Layer**, **Role**, **Level**, dan **Tim** pada konfigurasi yang sudah ada.
3. Pada formulir layer, gunakan **Role** yang sesuai dengan role tim di aplikasi.
4. Isi **Team Key** secara konsisten untuk layer dalam tim yang sama.
5. Isi **Auto Eskalasi (jam)** bila layer memerlukan eskalasi otomatis; kosongkan bila tidak diperlukan.
6. Simpan perubahan, lalu periksa kembali susunan layer dan pilihan penugasan pada tiket terkait.

**Hasil:** Struktur tim dapat digunakan untuk penugasan dan eskalasi tiket.

> **Perhatian:** Perubahan role, level, atau tim dapat memengaruhi daftar tiket yang tersedia bagi staf. Koordinasikan perubahan dengan penanggung jawab layanan.

**Perlu mengubah izin akun?** Gunakan **Settings → Roles** dan **Settings → Permissions** hanya jika Anda memiliki izin pengelolaannya. Periksa keterkaitan role dengan tim sebelum menyimpan perubahan.

## Kelola Template Form

1. Buka **Panduan → Manual Guide → Template Form**.
2. Gunakan pencarian atau filter **Kategori** untuk memeriksa form yang sudah tersedia.
3. Dengan izin pengelolaan form, buka formulir penambahan atau perubahan data.
4. Isi **Nama Form** dan pilih **Kategori** yang sesuai.
5. Lengkapi **Keterangan & Petunjuk Pengisian** dengan kegunaan form, bagian yang perlu diisi, dan tujuan pengiriman setelah form lengkap.
6. Pada **File Template**, unggah dokumen kosong berformat **PDF**, **DOCX**, atau **XLSX**, maksimal **12 MB per file**. Anda dapat menyediakan beberapa format dalam satu form.
7. Atur **Urutan Tampil** dan periksa **Aktif** sebelum menyimpan.
8. Setelah menyimpan, gunakan **Lihat Form** dan coba tautan unduhannya untuk memastikan file yang tersedia sudah benar.

![Kartu Template Form dengan pilihan format file untuk diunduh](03-knowledge-articles.png)

**Hasil:** Pengguna dapat mengunduh form aktif, membaca petunjuk, dan melengkapinya di perangkat masing-masing.

> **Tips:** Gunakan satu item untuk satu keperluan form. Sediakan DOCX atau XLSX bila pengguna perlu mengedit isinya, dan PDF bila diperlukan sebagai acuan atau untuk dicetak.

**Belum siap dipublikasikan?** Nonaktifkan **Aktif** untuk menyimpan draf. Form aktif wajib memiliki file template. Akun staf dapat memeriksa form nonaktif, sedangkan pengguna biasa hanya melihat form aktif.

**File ditolak saat diunggah?** Periksa format dan ukuran file. Gunakan DOCX atau XLSX tanpa macro; dokumen lama berformat DOC atau XLS perlu disimpan ulang ke format yang didukung.

## Temukan data aset dan perangkat

1. Buka **Aset Management → Non Akademik → Employees** untuk memeriksa data karyawan yang berkaitan dengan aset.
2. Buka **Aset Management → Non Akademik → Asset Perangkat** untuk melihat pencatatan perangkat.
3. Buka **Aset Management → Non Akademik → Stock Asset** untuk memeriksa persediaan perangkat sesuai akses Anda.
4. Gunakan pencarian pada daftar untuk menemukan data yang hendak diperiksa.
5. Buka data yang relevan dan cocokkan dengan catatan operasional sebelum melakukan perubahan.

**Hasil:** Anda menemukan data karyawan, perangkat, atau persediaan pada menu yang sesuai.

> **Tips:** Menu **Asset Switch** dan **Asset Access Point** memisahkan pencatatan perangkat jaringan. Periksa lokasi dan identitas perangkat agar data tidak tertukar.

## Pantau perpanjangan layanan

1. Buka **Renewal → Domain** untuk memeriksa layanan domain.
2. Buka **Renewal → Software** untuk memeriksa perpanjangan perangkat lunak.
3. Cari layanan yang akan diperpanjang dan periksa **Renewal Date**.
4. Pada data software, periksa **Pricing**, **Email Registered**, dan **PIC** sesuai kebutuhan.
5. Perbarui data setelah Anda memperoleh informasi perpanjangan yang benar, lalu simpan formulir.

**Hasil:** Data perpanjangan mencerminkan informasi layanan yang Anda kelola.

> **Tips:** PIC (*Person in Charge*) adalah penanggung jawab layanan. Akses menu perpanjangan tersedia bagi admin, super admin, dan tim infrastruktur yang berwenang.
