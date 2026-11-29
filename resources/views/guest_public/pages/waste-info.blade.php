@extends('guest_public.layouts.guest')

@section('title', 'Informasi Limbah')

@section('content')
    <section class="page-hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Informasi Limbah</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> PENGETAHUAN UMUM</div><h1>Kenali kategorinya, <em>pahami pengelolaannya.</em></h1></div><p>Informasi pengantar mengenai limbah B3 dan Non-B3. Penentuan klasifikasi dan penanganan perlu mengacu pada ketentuan yang berlaku.</p></div>
    </div></section>
    <section class="section"><div class="container">
        <div class="section-heading"><div><div class="section-kicker">KATEGORI LIMBAH</div><h2>Memahami perbedaan<br><em>secara umum.</em></h2></div><p>Informasi berikut bersifat pengantar dan tidak menggantikan penetapan klasifikasi atau panduan dari instansi berwenang.</p></div>
        <div class="waste-info-grid">
            <article class="waste-info-card waste-b3"><div class="waste-card-top"><span class="category-pill pill-amber">B3</span><span class="waste-card-symbol">✳</span></div><h3>Limbah B3</h3><p>Limbah Bahan Berbahaya dan Beracun adalah sisa suatu usaha dan/atau kegiatan yang mengandung Bahan Berbahaya dan Beracun.</p><div class="info-divider"></div><h4>Perlu diperhatikan</h4><ul><li>Identifikasi karakteristik limbah dilakukan oleh pihak yang berkompeten.</li><li>Pengelolaan mengikuti peraturan yang berlaku.</li><li>Pengangkutan dan pencatatan memerlukan informasi yang akurat.</li></ul></article>
            <article class="waste-info-card waste-non"><div class="waste-card-top"><span class="category-pill pill-green">NON-B3</span><span class="waste-card-symbol">⌁</span></div><h3>Limbah Non-B3</h3><p>Limbah yang tidak termasuk klasifikasi B3, dengan pengelolaan tetap memperhatikan ketentuan yang berlaku.</p><div class="info-divider"></div><h4>Prinsip pengelolaan</h4><ul><li>Pemilahan membantu proses pengelolaan berikutnya.</li><li>Pencatatan mendukung keterlacakan informasi.</li><li>Pengurangan dan pemanfaatan dipertimbangkan sesuai karakteristiknya.</li></ul></article>
        </div>
        <div class="info-disclaimer"><span class="disclaimer-icon">i</span><p><b>Catatan:</b> Informasi ini bersifat edukatif dan umum. Untuk klasifikasi dan tata cara resmi, rujuk regulasi terbaru serta instansi yang berwenang.</p></div>
    </div></section>
    <section class="section section-dark"><div class="container section-heading light-heading"><div><div class="section-kicker">PENCATATAN YANG TERSTRUKTUR</div><h2>Informasi yang baik<br><em>mendukung pengelolaan.</em></h2></div><a class="button button-light" href="{{ route('guest.flow') }}">Pelajari alur sistem <span>→</span></a></div></section>
@endsection
