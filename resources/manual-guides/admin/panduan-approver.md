---
title: Panduan Approver
description: Periksa kebutuhan tiket, berikan keputusan persetujuan, dan pantau urutan proses approval.
eyebrow: PERSETUJUAN
icon: heroicon-o-check-badge
order: 40
roles: ["approver"]
---

## Temukan tiket yang menunggu keputusan

1. Periksa notifikasi pada ikon lonceng bila Anda menerima permintaan persetujuan.
2. Buka **Ticketing → Tickets**.
3. Gunakan filter status **Pending Approval** untuk mempersempit daftar.
4. Temukan tiket yang tersedia untuk Anda, lalu periksa informasi kebutuhannya.

![Daftar tiket yang menunggu persetujuan](01-pending-approval.png)

**Hasil:** Anda menemukan tiket yang perlu diperiksa sebelum keputusan diberikan.

> **Tips:** Persetujuan dilakukan berdasarkan role dan urutan yang dikonfigurasi pada kategori tiket. Memiliki role approver tidak berarti setiap tiket **Pending Approval** dapat langsung Anda putuskan.

**Tiket dari notifikasi tidak tampil?** Minta administrator memeriksa hak akses tiket, penugasan, serta role pada urutan persetujuan.

## Periksa kebutuhan dan urutan persetujuan

1. Baca judul, deskripsi, kategori, lokasi, dan informasi pendukung tiket.
2. Periksa lampiran yang relevan sebelum membuat keputusan.
3. Pada detail tiket, lihat **Progres Persetujuan** untuk mengetahui urutan dan hasil keputusan yang sudah tercatat.
4. Periksa **Urutan**, **Approver**, **Status**, **Catatan**, dan **Waktu** bila tersedia.
5. Gunakan **Chat** untuk meminta penjelasan tambahan apabila akses percakapan tersedia bagi Anda.

**Hasil:** Anda memahami permintaan dan mengetahui posisi tiket dalam proses persetujuan.

> **Perhatian:** Berikan keputusan setelah kebutuhan cukup jelas. Catatan internal staf tidak dapat dibaca pengguna biasa; gunakan pesan publik bila pemohon perlu menanggapi pertanyaan Anda.

## Setujui permintaan

1. Kembali ke daftar **Tickets** dan buka tindakan pada tiket yang menunggu persetujuan Anda.
2. Pilih **Approve**.
3. Isi **Note** bila Anda perlu memberikan catatan keputusan.
4. Klik **Approve** pada dialog **Approve Ticket**.
5. Periksa status serta **Progres Persetujuan** setelah tindakan selesai.

![Dialog Approve Ticket dengan kolom Note](02-approve.png)

**Hasil:** Keputusan Anda tercatat sebagai **Disetujui**. Jika masih ada urutan berikutnya, tiket menunggu approver berikutnya; jika semua persetujuan selesai, tiket berlanjut menjadi **Assigned**.

> **Tips:** Tombol **Approve** hanya muncul ketika status tiket **Pending Approval** dan role akun Anda sesuai dengan urutan persetujuan yang sedang menunggu.

**Tombol tidak muncul?** Urutan belum sampai kepada role Anda, keputusan sudah diberikan, atau status tiket telah berubah. Muat ulang daftar dan periksa progresnya.

## Tolak permintaan dengan alasan yang jelas

1. Pada tindakan tiket yang menunggu keputusan Anda, pilih **Reject**.
2. Isi **Rejection Reason** dengan alasan yang dapat dipahami tim penanganan.
3. Klik **Reject** pada dialog **Reject Ticket**.
4. Periksa hasil keputusan pada **Progres Persetujuan**.

![Dialog Reject Ticket dengan kolom Rejection Reason](03-reject.png)

**Hasil:** Keputusan tercatat sebagai **Ditolak** dan tiket berstatus **Rejected/Out of Scope**.

> **Perhatian:** **Rejection Reason** wajib diisi. Jelaskan bagian permintaan yang tidak dapat disetujui agar tindak lanjutnya jelas.

## Pantau hasil keputusan

1. Buka kembali tiket yang telah Anda putuskan apabila masih tersedia dalam akses Anda.
2. Periksa **Progres Persetujuan** untuk melihat keputusan dan waktu tindakannya.
3. Periksa **Status** serta **Riwayat Penanganan** untuk mengetahui perkembangan berikutnya.
4. Koordinasikan koreksi keputusan dengan administrator dan penanggung jawab tiket bila diperlukan.

**Hasil:** Anda dapat memastikan keputusan sudah tercatat dan memahami kelanjutan prosesnya.

> **Tips:** Jika akun Anda juga mempunyai peran lain, gunakan panduan peran tersebut untuk pekerjaan penanganan tiket. Panduan ini berfokus pada tindakan persetujuan.
