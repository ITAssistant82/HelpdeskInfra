---
title: Panduan Tim IT
description: Kelola penugasan, percakapan, eskalasi, dan penyelesaian tiket sesuai tanggung jawab tim Anda.
eyebrow: TIM PENANGANAN
icon: heroicon-o-wrench-screwdriver
order: 30
roles: ["helpdesk_l1", "it_infra_l1", "it_infra_l2", "it_infra_l3", "network_team", "m365_team", "security_soc"]
---

## Tinjau antrean dan target layanan

1. Buka **Ticketing → Tickets**.
2. Gunakan pencarian dan filter untuk menemukan tiket yang membutuhkan tindak lanjut.
3. Periksa **Status**, prioritas, **SLA Deadline**, dan **SLA** pada daftar tiket.
4. Buka tiket yang menjadi tanggung jawab Anda, lalu baca **Ringkasan Penanganan** dan **Riwayat Penanganan**.

![Daftar tiket staf dengan SLA dan batas waktu layanan](01-ticket-list.png)

**Hasil:** Anda mengetahui tiket yang perlu ditangani dan batas waktu layanannya.

> **Tips:** SLA (*Service Level Agreement*) adalah target waktu layanan. Daftar tiket mengikuti tim, lapisan penanganan, penugasan utama, dan keterlibatan Anda sebagai helper.

**Tiket rekan tidak terlihat?** Tiket yang sudah ditugaskan kepada staf lain dapat berada di luar akses Anda. Minta penanggung jawab menggunakan **Summon** bila bantuan Anda memang diperlukan.

## Ambil atau tugaskan tiket

1. Temukan tiket dengan status **New** atau **Escalated**.
2. Buka daftar tindakan pada baris tiket.
3. Pilih **Take** untuk menjadikan diri Anda penangan utama, lalu konfirmasi **Yes, Take**.
4. Untuk menugaskan rekan, pilih **Assign**.
5. Pada **Assign to**, pilih staf yang sesuai, lalu klik **Assign**.
6. Periksa kembali penangan dan status tiket setelah tindakan selesai.

![Dialog Assign dengan pilihan Assign to](02-assign.png)

**Hasil:** Tiket memiliki penangan utama dan berstatus **Assigned**.

> **Tips:** Pilihan penerima penugasan mengikuti tim dan lapisan penanganan tiket. PIC (*Person in Charge*) adalah orang yang bertanggung jawab atas pekerjaan tersebut.

**Pilihan staf kosong?** Periksa konfigurasi tim, role, dan **Ticket Layers** bersama administrator. Jangan mengalihkan tiket ke staf yang tidak sesuai tanggung jawabnya.

## Mulai pekerjaan dan catat komunikasi

1. Pada tiket berstatus **Assigned**, pilih **Start**.
2. Isi **Note (optional)** bila Anda perlu mencatat konteks awal, lalu klik **Start**.
3. Buka **Chat** untuk membaca kebutuhan pemohon dan mengirimkan perkembangan pekerjaan.
4. Tulis pesan pada **Tulis pesan…**, lalu gunakan **Kirim pesan** atau **Enter**.
5. Untuk catatan khusus staf, aktifkan **Catatan internal** sebelum mengirimkan pesan.
6. Pastikan **Catatan internal** tidak aktif ketika informasi perlu dibaca pemohon.

![Chat staf dengan pilihan Catatan internal](03-internal-chat.png)

**Hasil:** Status menjadi **In Progress** dan komunikasi tercatat dalam tiket.

> **Perhatian:** Pesan publik dapat dibaca pemohon. Catatan internal hanya dapat dibaca staf yang memiliki akses percakapan tiket.

## Kelola pekerjaan yang menunggu

1. Pada tiket berstatus **Assigned** atau **In Progress**, pilih tindakan sesuai kondisi: **Pending User**, **Pending Vendor**, atau **Pending Procurement**.
2. Isi **Reason (optional)** untuk menjelaskan hal yang masih ditunggu.
3. Klik **Set Pending**.
4. Sampaikan permintaan informasi melalui pesan publik bila Anda menunggu tanggapan pemohon.
5. Setelah hambatan selesai, pilih **Resume**, lalu konfirmasi **Yes, Resume**.

**Hasil:** Status menunjukkan alasan pekerjaan tertunda. Setelah **Resume**, tiket kembali menjadi **In Progress**.

> **Tips:** Gunakan alasan yang spesifik, misalnya dokumen yang belum diterima atau jadwal vendor yang sedang dikonfirmasi.

**Mengapa tombol tidak tersedia?** Tindakan mengikuti status tiket. Periksa status terbaru sebelum memilih tindakan berikutnya.

## Libatkan helper dan lakukan eskalasi

1. Untuk meminta bantuan pada tiket **Assigned** atau **In Progress**, pilih **Summon**.
2. Pilih staf melalui **Cari User**, lalu klik **Summon**.
3. Jelaskan pekerjaan yang dibutuhkan melalui **Chat**; gunakan catatan internal untuk koordinasi khusus staf.
4. Bila tiket perlu dipindahkan ke lapisan penanganan lain, pilih **Eskalasi**.
5. Pada **Tujuan Layer**, pilih tujuan yang tersedia, lalu klik **Eskalasi**.
6. Periksa **Riwayat Penanganan** dan daftar tiket setelah pengalihan.

**Hasil:** Helper terlibat dalam penanganan, atau tiket diteruskan ke lapisan yang dipilih.

> **Perhatian:** Eskalasi dapat mengubah penugasan dan akses tiket. Catat diagnosis serta tindakan yang sudah dilakukan agar tim penerima dapat melanjutkan pekerjaan.

**Layer tujuan tidak tersedia?** Hubungi administrator untuk memeriksa susunan **Ticket Layers** dan tim terkait.

## Selesaikan, tutup, atau buka kembali tiket

1. Setelah pekerjaan pada tiket **In Progress** selesai, pilih **Solve**.
2. Isi **Resolution Note** dengan penyebab, tindakan, dan hasil pemeriksaan, lalu klik **Solve**.
3. Untuk menutup tiket berstatus **Solved**, pilih **Close**.
4. Pilih **Kategori Pekerjaan** sesuai pekerjaan yang telah dilakukan, lalu klik **Close**. Pilihan kategori wajib diisi sebelum tiket ditutup.
5. Jika masalah pada tiket **Solved** atau **Closed** perlu dikerjakan kembali, pilih **Reopen**, lalu konfirmasi **Yes, Reopen**.
6. Kirim perkembangan yang perlu diketahui pemohon melalui **Chat**.

**Hasil:** Penyelesaian tercatat dengan status **Solved** atau **Closed**. Tiket yang dibuka ulang berstatus **Reopened**.

> **Tips:** Catatan solusi sebaiknya cukup jelas agar staf lain dapat memahami hasil pekerjaan tanpa mengulang diagnosis.

**Kategori apa yang dipilih saat Close?** Pilih salah satu dari delapan kelompok pekerjaan: **Helpdesk & User Support**, **Email / Account Management**, **Troubleshoot / Migrasi Sistem**, **Server & Infrastruktur**, **SOC / Keamanan Informasi**, **Printer**, **Network & Eskalasi**, atau **Koordinasi, Project & Reporting**. Kategori pekerjaan ini terpisah dari kategori awal tiket.

## Gunakan ekspor dan impor dengan cermat

1. Pada daftar **Tickets**, klik **Export Tiket** untuk memperoleh file data tiket sesuai akses Anda.
2. Periksa nomor tiket dan kolom yang akan diperbarui pada file tersebut. Kolom **Kategori** menampilkan hasil pilihan saat **Close**; jika belum diisi, kategori awal tiket yang ditampilkan. File ekspor tidak memuat kolom **Judul**, **Subkategori**, dan **Catatan Penutupan**.
3. Klik **Import Tiket** bila Anda memang perlu memperbarui data melalui file.
4. Unggah file melalui **File Excel**, lalu jalankan tindakan impor pada dialog.
5. Baca pemberitahuan hasil impor dan periksa kembali tiket yang terdampak.

**Hasil:** Data diekspor, atau baris file diterapkan melalui proses impor.

> **Perhatian:** Gunakan file hasil **Export Tiket** sebagai acuan. Nomor tiket yang ditemukan akan diperbarui; baris tanpa nomor atau dengan nomor yang tidak ditemukan akan dibuat sebagai tiket baru. Periksa file sebelum mengimpor untuk mencegah duplikasi.

**Perlu memperbarui tiket lama?** Pertahankan **Nomor Tiket** agar pilihan kategori pada hasil penutupan tidak mengubah kategori penanganan awal. Judul dan catatan penutupan yang sudah tersimpan tetap digunakan bila kolom tersebut tidak ada pada file. Untuk tiket baru, gunakan kategori yang dapat dikenali secara unik; bila kategori awal tidak dapat ditentukan dari format ringkas, gunakan format lama yang masih memuat **Kategori Utama** dan rincian yang diperlukan.

**Menutup tiket melalui impor?** Isi **Kategori** dengan salah satu dari delapan kategori pekerjaan sebelum mengubah status menjadi **Closed**. File lama dengan kolom **Kategori Pekerjaan** juga didukung. Tiket lama yang sudah ditutup tetap mempertahankan riwayat penutupannya.
