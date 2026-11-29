<?php

return [
    'home' => [
        'label' => 'Beranda',
        'route' => 'guest.home',
        'content' => [
            'hero' => [
                'label' => 'Hero Beranda',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'SISTEM INFORMASI PENGELOLAAN LIMBAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Setiap perjalanan limbah,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'tercatat dengan baik.'],
                    'lead' => ['label' => 'Deskripsi hero', 'default' => 'Satu sistem terintegrasi untuk mendukung pencatatan pengangkutan dan rekapitulasi tonase limbah B3 maupun Non-B3 secara lebih tertata.'],
                    'visual_title' => ['label' => 'Judul kotak animasi', 'default' => 'Alur Sistem'],
                    'visual_description' => ['label' => 'Deskripsi kotak animasi', 'default' => 'Dari pengangkutan hingga rekapitulasi'],
                    'step_one' => ['label' => 'Tahap animasi 01', 'default' => 'Catat Perjalanan'],
                    'step_two' => ['label' => 'Tahap animasi 02', 'default' => 'Verifikasi Tonase'],
                    'trust_note' => ['label' => 'Ringkasan manfaat', 'default' => 'Alur pencatatan yang terstruktur · Informasi mudah ditelusuri'],
                    'bottom_note' => ['label' => 'Teks penutup hero', 'default' => 'DIRANCANG UNTUK PENGELOLAAN YANG LEBIH TERUKUR'],
                ],
            ],
            'about' => [
                'label' => 'Tentang Sistem',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'TENTANG SISTEM'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Data yang tertata,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'keputusan lebih bermakna.'],
                    'description' => ['label' => 'Deskripsi', 'default' => 'Wastera merupakan sistem informasi terintegrasi yang dirancang untuk membantu pencatatan proses pengangkutan, penimbangan, verifikasi, dan rekapitulasi tonase limbah.'],
                    'link_label' => ['label' => 'Teks tautan', 'default' => 'Pelajari pengangkutan limbah'],
                ],
            ],
            'features' => [
                'label' => 'Fitur Utama',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'FITUR UTAMA'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Dirancang untuk alur'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'yang saling terhubung.'],
                    'intro' => ['label' => 'Pengantar fitur', 'default' => 'Setiap tahap berkontribusi membentuk informasi yang utuh—mulai dari pencatatan hingga rekapitulasi.'],
                    'feature_one_title' => ['label' => 'Fitur 01', 'default' => 'Pencatatan pengangkutan'],
                    'feature_one_description' => ['label' => 'Deskripsi fitur 01', 'default' => 'Informasi perjalanan dalam satu alur'],
                    'feature_two_title' => ['label' => 'Fitur 02', 'default' => 'Penimbangan & verifikasi'],
                    'feature_two_description' => ['label' => 'Deskripsi fitur 02', 'default' => 'Tahap pemeriksaan data yang terstruktur'],
                    'feature_three_title' => ['label' => 'Fitur 03', 'default' => 'Rekapitulasi tonase'],
                    'feature_three_description' => ['label' => 'Deskripsi fitur 03', 'default' => 'Ringkasan berdasarkan data tercatat'],
                ],
            ],
            'learning' => [
                'label' => 'Ruang Belajar Limbah',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'RUANG BELAJAR LIMBAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Digitalisasi berjalan bersama'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'pemahaman yang benar.'],
                    'intro' => ['label' => 'Pengantar', 'default' => 'Kenali klasifikasi, pahami pengelolaan, dan lihat rujukan resmi sebelum menerapkannya.'],
                    'card_one_title' => ['label' => 'Judul materi 01', 'default' => 'Kenali B3 dan Non-B3'],
                    'card_one_description' => ['label' => 'Deskripsi materi 01', 'default' => 'Pelajari perbedaan umum, risiko, dan pentingnya identifikasi yang benar.'],
                    'card_two_title' => ['label' => 'Judul materi 02', 'default' => 'Ikuti tahapan pengelolaan'],
                    'card_two_description' => ['label' => 'Deskripsi materi 02', 'default' => 'Pahami alur pemilahan, penyimpanan, dokumen, pengangkutan, dan pencatatan.'],
                ],
            ],
            'registered-users' => [
                'label' => 'Akses Pengguna Terdaftar',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'AKSES PENGGUNA TERDAFTAR'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Siap melanjutkan'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'ke dalam sistem?'],
                    'description' => ['label' => 'Deskripsi', 'default' => 'Login menggunakan akun yang telah diberikan oleh Administrator. Setelah autentikasi, sistem membuka ruang kerja sesuai peran dan hak akses akun.'],
                ],
            ],
        ],
    ],
    'transport' => [
        'label' => 'Pengangkutan Limbah',
        'route' => 'guest.transport',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Pengangkutan',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'PROSES PENGELOLAAN'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Pengangkutan limbah,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'tercatat dalam satu alur.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Gambaran umum pencatatan pengangkutan limbah B3 dan Non-B3, dari perjalanan hingga penimbangan dan verifikasi.'],
                ],
            ],
            'process' => [
                'label' => 'Proses Pengangkutan',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'PROSES PENGANGKUTAN'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Informasi yang tepat'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'di setiap perpindahan.'],
                    'description' => ['label' => 'Deskripsi proses', 'default' => 'Pencatatan yang konsisten membantu keterlacakan informasi perjalanan dan mendukung rekapitulasi tonase pada tahap berikutnya. Pelaksanaan tetap mengikuti ketentuan dan prosedur yang berlaku.'],
                    'stage_one_title' => ['label' => 'Tahap 01', 'default' => 'Rencana perjalanan'],
                    'stage_one_description' => ['label' => 'Deskripsi tahap 01', 'default' => 'Identifikasi informasi awal pengangkutan'],
                    'stage_two_title' => ['label' => 'Tahap 02', 'default' => 'Pelaksanaan & penimbangan'],
                    'stage_two_description' => ['label' => 'Deskripsi tahap 02', 'default' => 'Pencatatan perjalanan dan hasil timbang'],
                    'stage_three_title' => ['label' => 'Tahap 03', 'default' => 'Verifikasi & rekapitulasi'],
                    'stage_three_description' => ['label' => 'Deskripsi tahap 03', 'default' => 'Peninjauan data untuk ringkasan tonase'],
                ],
            ],
            'categories' => [
                'label' => 'Kategori Limbah',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'DUA KATEGORI LIMBAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Pencatatan yang mempertimbangkan'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'karakteristik limbah.'],
                    'description' => ['label' => 'Pengantar', 'default' => 'Pengelompokan mengikuti klasifikasi yang berlaku dan penetapan pihak berwenang.'],
                    'b3_description' => ['label' => 'Deskripsi kategori B3', 'default' => 'Limbah yang memiliki karakteristik berbahaya dan/atau beracun sehingga pengelolaannya memerlukan perhatian khusus sesuai ketentuan yang berlaku.'],
                    'non_b3_description' => ['label' => 'Deskripsi kategori Non-B3', 'default' => 'Limbah yang tidak termasuk kategori B3. Pengelolaan dan pencatatannya tetap perlu mengikuti ketentuan yang berlaku.'],
                ],
            ],
            'closing' => [
                'label' => 'Ajakan Lihat Alur',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'LANGKAH BERIKUTNYA'],
                    'headline' => ['label' => 'Judul ajakan', 'default' => 'Lihat bagaimana setiap tahap saling terhubung.'],
                    'button_label' => ['label' => 'Teks tombol', 'default' => 'Jelajahi alur sistem'],
                ],
            ],
        ],
    ],
    'recap' => [
        'label' => 'Rekapitulasi Tonase',
        'route' => 'guest.recap',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Rekapitulasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'RINGKASAN DATA'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Dari catatan harian,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'menjadi gambaran utuh.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Halaman ini menjelaskan susunan informasi rekapitulasi tanpa menampilkan data operasional.'],
                ],
            ],
            'dashboard' => [
                'label' => 'Ringkasan Rekapitulasi',
                'fields' => [
                    'title' => ['label' => 'Judul ringkasan', 'default' => 'Ikhtisar pengangkutan'],
                    'chart_title' => ['label' => 'Judul bagian kategori', 'default' => 'Pengelompokan tonase'],
                    'chart_description' => ['label' => 'Keterangan bagian kategori', 'default' => 'Tonase dikelompokkan berdasarkan kategori limbah dan periode pencatatan.'],
                    'report_title' => ['label' => 'Judul format laporan', 'default' => 'Elemen laporan rekapitulasi'],
                    'report_description' => ['label' => 'Keterangan format laporan', 'default' => 'Periode pelaporan, kategori limbah, dan total netto yang telah diverifikasi.'],
                ],
            ],
        ],
    ],
    'flow' => [
        'label' => 'Alur Sistem',
        'route' => 'guest.flow',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Alur Sistem',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'ALUR PENCATATAN'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Dari jadwal sampai rekap,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'terhubung dalam satu alur.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Gambaran ini mengikuti tahapan ERP WASTERA yang tersedia. Prosedur lapangan tetap perlu mengacu pada SOP perusahaan yang telah disahkan.'],
                ],
            ],
            'intro' => [
                'label' => 'Pengantar Tahapan',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'BAGAIMANA SISTEM BEKERJA'],
                    'description' => ['label' => 'Deskripsi', 'default' => 'Visualisasi berikut menjelaskan alur informasi secara umum, bukan pengganti prosedur operasional atau ketentuan yang berlaku.'],
                ],
            ],
            'step-00' => [
                'label' => 'Tahap 00 · Identifikasi',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'KEGIATAN OPERASIONAL · SEBELUM PENCATATAN ERP'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Limbah dihasilkan dan diidentifikasi'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Kenali sumber limbah. Penetapan kategori dan penanganan mengikuti ketentuan serta proses yang berwenang; tahap ini bukan pencatatan inventaris di WASTERA.'],
                ],
            ],
            'step-01' => [
                'label' => 'Tahap 01 · Jadwal',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'PETUGAS OPERASIONAL · JADWAL PENGANGKUTAN'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Buat jadwal dan transaksi'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Petugas Operasional memilih vendor, kendaraan, jenis limbah, lokasi, serta mengisi tonase dokumen bila tersedia.'],
                ],
            ],
            'step-02' => [
                'label' => 'Tahap 02 · Tara',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'PETUGAS TIMBANG · TRANSAKSI YANG SAMA'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Catat Tara sebelum pemuatan'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Berat kendaraan kosong dicatat sebagai Tara sebelum limbah dimuat. Kendaraan dan transaksi harus sesuai.'],
                ],
            ],
            'step-03' => [
                'label' => 'Tahap 03 · Pemuatan',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'PROSES LAPANGAN · MENGIKUTI SOP'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Limbah dimuat sesuai prosedur'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Urutan lokasi, pengamanan, serta cara pemuatan ditentukan oleh SOP dan persyaratan organisasi yang berlaku.'],
                ],
            ],
            'step-04' => [
                'label' => 'Tahap 04 · Bruto',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'PETUGAS TIMBANG · TRANSAKSI YANG SAMA'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Catat Bruto setelah pemuatan'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Berat kendaraan beserta muatan dicatat sebagai Bruto pada transaksi pengangkutan yang sama.'],
                ],
            ],
            'step-05' => [
                'label' => 'Tahap 05 · Netto',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'SISTEM · PERHITUNGAN OTOMATIS'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Netto dihitung dari dua hasil timbang'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Rumusnya Netto = Bruto − Tara. Contoh: 18.000 kg − 8.000 kg = 10.000 kg (10 ton).'],
                ],
            ],
            'step-06' => [
                'label' => 'Tahap 06 · Dokumen',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'PETUGAS OPERASIONAL · DOKUMEN'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Lengkapi dokumen yang tersedia'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Dokumen pengangkutan dilengkapi dan diperiksa sesuai jenis transaksi serta ketentuan yang sudah ditetapkan.'],
                ],
            ],
            'step-07' => [
                'label' => 'Tahap 07 · Pemeriksaan',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'SUPERVISOR · PEMERIKSAAN'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Periksa data dan selisih'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Supervisor meninjau transaksi, hasil penimbangan, dokumen, serta perbandingan tonase bila tersedia.'],
                ],
            ],
            'step-08' => [
                'label' => 'Tahap 08 · Keputusan',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'SUPERVISOR · KEPUTUSAN'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Setujui, tolak, atau minta revisi'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Keputusan dilakukan oleh Supervisor dengan permission terkait. Tolak dan Minta Revisi mewajibkan alasan.'],
                ],
            ],
            'step-09' => [
                'label' => 'Tahap 09 · Rekapitulasi',
                'fields' => [
                    'caption' => ['label' => 'Pelaku atau konteks', 'default' => 'REKAPITULASI · TRANSAKSI DISETUJUI'],
                    'title' => ['label' => 'Judul tahap', 'default' => 'Netto yang disetujui masuk rekap'],
                    'description' => ['label' => 'Deskripsi tahap', 'default' => 'Rekapitulasi final memuat transaksi yang disetujui dengan data Netto lengkap. Administrasi biaya dan invoice dicatat terpisah sesuai kebutuhan.'],
                ],
            ],
            'summary' => [
                'label' => 'Penutup Alur',
                'fields' => [
                    'quote' => ['label' => 'Kutipan', 'default' => 'Rekapitulasi yang bermanfaat berawal dari pencatatan yang jelas dan tahapan verifikasi yang tertata.'],
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'PENCATATAN TERINTEGRASI'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Jelas di setiap tahap,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'terhubung dalam satu sistem.'],
                    'description' => ['label' => 'Deskripsi', 'default' => 'WASTERA menghubungkan pencatatan jadwal, transaksi, penimbangan, dokumen, pemeriksaan, dan rekapitulasi dalam ERP sesuai permission pengguna.'],
                ],
            ],
        ],
    ],
    'articles' => [
        'label' => 'Artikel & Informasi',
        'route' => 'guest.articles',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Artikel',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'WAWASAN PENGELOLAAN LIMBAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Informasi yang membantu,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'pengetahuan yang bertumbuh.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Artikel publik tentang pengurangan, pemilahan, teknologi, keselamatan, dan perkembangan informasi lingkungan.'],
                ],
            ],
            'empty-state' => [
                'label' => 'Tampilan Saat Artikel Kosong',
                'fields' => [
                    'title' => ['label' => 'Judul pesan', 'default' => 'Artikel belum tersedia'],
                    'description' => ['label' => 'Deskripsi pesan', 'default' => 'Belum ada artikel yang diterbitkan. Konten publik hanya ditampilkan setelah Admin menerbitkannya.'],
                    'link_label' => ['label' => 'Teks tautan', 'default' => 'Jelajahi materi edukasi'],
                ],
            ],
        ],
    ],
    'contact' => [
        'label' => 'Kontak',
        'route' => 'guest.contact',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Kontak',
                'fields' => [
                    'eyebrow' => ['label' => 'Label halaman', 'default' => 'HUBUNGI KAMI'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Ada yang ingin'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'Anda tanyakan?'],
                    'description' => ['label' => 'Deskripsi', 'default' => 'Kirim pertanyaan melalui formulir. Pesan akan tersimpan dan dapat ditinjau oleh Admin pada menu Halaman Publik bagian Kontak.'],
                ],
            ],
            'contact' => [
                'label' => 'Informasi dan formulir kontak',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'INFORMASI KONTAK'],
                    'headline_before' => ['label' => 'Judul bagian', 'default' => 'Kami siap mendengar'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'masukan Anda.'],
                    'description' => ['label' => 'Keterangan kontak', 'default' => 'Pesan yang dikirim melalui formulir ini tersimpan untuk ditinjau Admin.'],
                    'form_title' => ['label' => 'Judul formulir', 'default' => 'Kirim pertanyaan'],
                    'form_note' => ['label' => 'Keterangan formulir', 'default' => 'Pesan akan tersimpan untuk ditinjau Admin.'],
                    'submit_label' => ['label' => 'Teks tombol', 'default' => 'Kirim pesan'],
                    'privacy_note' => ['label' => 'Catatan privasi', 'default' => 'Pesan disimpan agar dapat ditinjau oleh Admin. Hindari mengirimkan informasi sensitif.'],
                    'disclaimer' => ['label' => 'Catatan formulir', 'default' => 'Pesan tersimpan di sistem dan dapat dibaca oleh Admin. Jangan sertakan informasi sensitif.'],
                ],
            ],
        ],
    ],
    'digitalization' => [
        'label' => 'Digitalisasi & Edukasi',
        'route' => 'guest.digitalization',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Digitalisasi & Edukasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'RUANG DIGITAL WASTERA'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Jelajahi dunia limbah,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'pelajari setiap langkah.'],
                    'lead' => ['label' => 'Deskripsi hero', 'default' => 'Jelajahi materi pengelolaan limbah dan kenali bagaimana pencatatan digital membantu menghubungkan proses pengangkutan, penimbangan, pemeriksaan, dan rekapitulasi.'],
                    'button_label' => ['label' => 'Teks tombol', 'default' => 'Mulai petualangan belajar'],
                    'note' => ['label' => 'Catatan edukasi', 'default' => 'Materi publik bersifat umum. Ikuti ketentuan resmi dan prosedur yang berlaku untuk kegiatan operasional.'],
                ],
            ],
            'deck' => [
                'label' => 'Tarik Kartu Belajar',
                'fields' => [
                    'kicker' => ['label' => 'Label bagian', 'default' => 'TARIK KARTU BELAJAR'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Hari ini enaknya'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'belajar apa dulu?'],
                    'intro' => ['label' => 'Petunjuk kartu', 'default' => 'Acak kartu untuk memilih materi. Kartu akan terbuka dan memberi jalan langsung ke topik pilihan.'],
                    'draw_count' => ['label' => 'Jumlah kartu yang diacak', 'default' => '3', 'type' => 'integer', 'min' => 1, 'max' => 24, 'preview_attribute' => 'data-draw-count'],
                    'draw_button' => ['label' => 'Teks tombol acak', 'default' => 'Acak'],
                    'status' => ['label' => 'Status awal kartu', 'default' => 'Semua kartu masih tertutup. Tekan tombol acak untuk membuka pilihan materi hari ini.'],
                    'disclaimer' => ['label' => 'Catatan dek', 'default' => 'Pilihan kartu disimpan sementara di tab ini agar tetap terbuka saat kamu kembali. Tidak ada akun, skor, atau progres jangka panjang yang disimpan.'],
                ],
            ],
            'closing' => [
                'label' => 'Penutup Digitalisasi & Edukasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'LANJUTKAN JELAJAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Belajar dengan nyaman,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'berhenti kapan saja.'],
                    'description' => ['label' => 'Deskripsi penutup', 'default' => 'Semua materi tetap berupa informasi umum. Untuk langkah operasional, rujuk SOP perusahaan dan peraturan resmi.'],
                ],
            ],
        ],
    ],
    'education' => [
        'label' => 'Edukasi Limbah',
        'route' => 'guest.education',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Edukasi Limbah',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'DIGITALISASI & EDUKASI'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Kenali limbah,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'kelola dengan bijak.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Pengantar untuk memahami limbah B3 dan Non-B3. Penetapan kategori, cara penanganan, dan kewajiban operasional harus mengacu pada peraturan serta hasil identifikasi yang berwenang.'],
                ],
            ],
            'basics' => [
                'label' => 'Dasar Pengelolaan',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'DASAR PENGELOLAAN'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Mulai dari memahami'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'jenis limbahnya.'],
                    'description' => ['label' => 'Pengantar kartu', 'default' => 'Pemilahan yang tepat dan pencatatan yang tertib membantu informasi limbah tetap dapat ditelusuri pada tahap berikutnya.'],
                ],
            ],
            'risk' => [
                'label' => 'Prinsip Pengelolaan',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'MENGAPA PERLU DIKELOLA?'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Perlindungan dimulai'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'dari proses yang tertib.'],
                    'description_one' => ['label' => 'Paragraf pertama', 'default' => 'Pelepasan atau penanganan yang tidak sesuai dapat mencemari air, tanah, dan udara; membahayakan kesehatan; serta mengganggu lingkungan sekitar. Risiko dan dampaknya bergantung pada jenis, jumlah, sifat, dan cara paparan limbah.'],
                    'description_two' => ['label' => 'Paragraf kedua', 'default' => 'Identifikasi yang benar, pemilahan, wadah yang sesuai, penyimpanan aman, dan dokumentasi mendukung pengendalian risiko. Ikuti petunjuk pihak berwenang dan prosedur keselamatan kerja yang berlaku.'],
                ],
            ],
            'tools' => [
                'label' => 'Perangkat Edukasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'COBA & PAHAMI'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Belajar dengan'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'contoh sederhana.'],
                    'description' => ['label' => 'Deskripsi', 'default' => 'Simulasikan perhitungan berat Netto atau uji pemahaman lewat kuis singkat.'],
                ],
            ],
        ],
    ],
    'classification' => [
        'label' => 'Klasifikasi',
        'route' => 'guest.classification',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Klasifikasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'KLASIFIKASI & KARAKTERISTIK'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Kenali potensi bahaya,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'jangan menebak kategori.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Karakteristik, sumber, dan hasil pemeriksaan menentukan klasifikasi. Nama proses atau rupa fisik saja tidak cukup untuk menyimpulkan suatu limbah sebagai B3 atau Non-B3.'],
                ],
            ],
            'hazards' => [
                'label' => 'Karakteristik Bahaya',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'KARAKTERISTIK BAHAYA'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Simbol adalah peringatan,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'bukan hasil klasifikasi.'],
                    'description' => ['label' => 'Pengantar karakteristik', 'default' => 'Contoh berikut menggambarkan jenis bahaya secara umum. Gunakan simbol dan label resmi yang sesuai ketentuan untuk limbah yang telah diidentifikasi.'],
                    'disclaimer' => ['label' => 'Catatan ilustrasi', 'default' => 'Ikon di atas hanya ilustrasi edukatif, bukan label resmi, bukan pengganti lembar data keselamatan, dan bukan dasar untuk menentukan klasifikasi.'],
                ],
            ],
            'industry' => [
                'label' => 'Contoh dari Kegiatan Industri',
                'fields' => [
                    'eyebrow' => ['label' => 'Label bagian', 'default' => 'CONTOH DARI KEGIATAN INDUSTRI'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Sumber serupa belum tentu'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'memiliki kategori sama.'],
                    'description' => ['label' => 'Pengantar contoh', 'default' => 'Lakukan identifikasi terhadap proses, bahan yang digunakan, sifat limbah, dan ketentuan klasifikasi yang berlaku.'],
                ],
            ],
        ],
    ],
    'videos' => [
        'label' => 'Video Edukasi',
        'route' => 'guest.videos',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Video Edukasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'BELAJAR MELALUI VIDEO'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Video pilihan,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'untuk belajar lebih mudah.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Video dimuat dari YouTube setelah tombol putar ditekan. WASTERA hanya menampilkan tautan yang ditambahkan dan diterbitkan Admin; hak penggunaan tetap menjadi tanggung jawab penerbit.'],
                ],
            ],
            'empty-state' => [
                'label' => 'Tampilan Saat Video Kosong',
                'fields' => [
                    'title' => ['label' => 'Judul pesan', 'default' => 'Video belum tersedia'],
                    'description' => ['label' => 'Deskripsi pesan', 'default' => 'Belum ada video yang diterbitkan. Coba kembali nanti atau jelajahi materi edukasi lainnya.'],
                    'button_label' => ['label' => 'Teks tautan edukasi', 'default' => 'Buka materi edukasi'],
                ],
            ],
            'filter' => [
                'label' => 'Pencarian Video',
                'fields' => [
                    'search_placeholder' => ['label' => 'Contoh pencarian', 'default' => 'Cari judul, deskripsi, atau kategori...'],
                    'category_label' => ['label' => 'Label filter kategori', 'default' => 'Filter kategori'],
                    'search_button' => ['label' => 'Teks tombol pencarian', 'default' => 'Cari video'],
                ],
            ],
            'disclaimer' => [
                'label' => 'Catatan Video',
                'fields' => [
                    'body' => ['label' => 'Catatan penggunaan video', 'default' => 'Saat video diputar, browser terhubung ke YouTube. Setiap video tetap milik penerbitnya; halaman ini tidak menyatakan konten pihak lain sebagai produksi WASTERA.'],
                ],
            ],
        ],
    ],
    'management-guide' => [
        'label' => 'Panduan Pengelolaan',
        'route' => 'guest.management-guide',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Panduan Pengelolaan',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'PANDUAN EDUKASI'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Kenali tahapannya,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'ikuti aturan yang berlaku.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Gambaran edukatif tentang siklus pengelolaan limbah. Persyaratan rinci bergantung pada klasifikasi limbah, jenis kegiatan, dan peraturan yang berlaku.'],
                ],
            ],
            'disclaimer' => [
                'label' => 'Catatan Panduan',
                'fields' => [
                    'body' => ['label' => 'Catatan penting', 'default' => 'Ini bukan SOP operasional atau nasihat hukum. Konfirmasi persyaratan teknis, izin, penyimpanan, pengangkutan, dan dokumen kepada instansi berwenang serta penanggung jawab lingkungan perusahaan.'],
                ],
            ],
            'closing' => [
                'label' => 'Tautan Lanjutan',
                'fields' => [
                    'flow_label' => ['label' => 'Teks tautan alur', 'default' => 'Lihat alur pencatatan WASTERA'],
                    'regulations_label' => ['label' => 'Teks tautan regulasi', 'default' => 'Periksa rujukan regulasi'],
                ],
            ],
        ],
    ],
    'glossary' => [
        'label' => 'Kamus Istilah',
        'route' => 'guest.glossary',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Kamus Istilah',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'KAMUS ISTILAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Istilah teknis,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'dijelaskan sederhana.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Pengertian singkat untuk membantu memahami informasi pengelolaan limbah dan proses penimbangan.'],
                ],
            ],
            'search' => [
                'label' => 'Pencarian Kamus',
                'fields' => [
                    'label' => ['label' => 'Label pencarian', 'default' => 'Cari istilah'],
                    'placeholder' => ['label' => 'Contoh pencarian', 'default' => 'Contoh: Tara, Sludge, Manifest...'],
                    'disclaimer' => ['label' => 'Catatan kamus', 'default' => 'Arti pada kamus ini adalah pengantar, bukan definisi hukum yang lengkap. Untuk keperluan kepatuhan, rujuk dokumen peraturan resmi.'],
                ],
            ],
        ],
    ],
    'regulations' => [
        'label' => 'Regulasi',
        'route' => 'guest.regulations',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Regulasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'RUJUKAN PEMERINTAH'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Peraturan resmi,'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'selalu periksa sumbernya.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Informasi di bawah merujuk ke basis data peraturan resmi. Peraturan dapat mengalami perubahan; periksa status dan naskah terbaru sebelum digunakan.'],
                ],
            ],
            'disclaimer' => [
                'label' => 'Catatan Regulasi',
                'fields' => [
                    'body' => ['label' => 'Catatan verifikasi', 'default' => 'Ringkasan ini bukan nasihat hukum dan tidak menggantikan pemeriksaan perubahan, aturan turunan, lampiran, atau ketentuan sektoral terbaru. Periksa sumber resmi sebelum digunakan.'],
                ],
            ],
        ],
    ],
    'quiz' => [
        'label' => 'Kuis',
        'route' => 'guest.quiz',
        'content' => [
            'hero' => [
                'label' => 'Pengantar Kuis Edukasi',
                'fields' => [
                    'eyebrow' => ['label' => 'Label hero', 'default' => 'ARENA KUIS WASTERA'],
                    'headline_before' => ['label' => 'Judul utama', 'default' => 'Siap menjawab?'],
                    'headline_emphasis' => ['label' => 'Penekanan judul', 'default' => 'Raih skor tertinggi.'],
                    'description' => ['label' => 'Deskripsi hero', 'default' => 'Jawab satu per satu sebelum waktu habis, kumpulkan poin, dan pelajari pembahasan. Kuis berjalan langsung di perangkat ini tanpa akun.'],
                ],
            ],
            'settings' => [
                'label' => 'Pengaturan Kuis',
                'fields' => [
                    'seconds_per_question' => ['label' => 'Waktu per soal (detik)', 'default' => '20', 'type' => 'integer', 'min' => 5, 'max' => 300, 'preview_attribute' => 'data-quiz-seconds-per-question'],
                ],
            ],
            'arena' => [
                'label' => 'Tampilan Arena Kuis',
                'fields' => [
                    'eyebrow' => ['label' => 'Label misi', 'default' => 'MISI EDUKASI'],
                    'headline_before' => ['label' => 'Judul arena', 'default' => 'Uji wawasanmu'],
                    'headline_emphasis' => ['label' => 'Penekanan judul arena', 'default' => 'di arena WASTERA!'],
                    'description' => ['label' => 'Deskripsi arena', 'default' => 'Pilih jawaban tercepat dan tepat. Setiap soal punya waktu sesuai pengaturan. Jawaban benar menambah poin; makin cepat, makin tinggi bonusnya.'],
                    'start_label' => ['label' => 'Teks tombol mulai', 'default' => 'Mulai misi'],
                ],
            ],
        ],
    ],
];
