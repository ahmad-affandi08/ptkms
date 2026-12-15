import { usePage } from '@inertiajs/react';
import { localePath } from '@/lib/utils';

const en = {
    Beranda: 'Home',
    Tentang: 'About',
    Layanan: 'Services',
    Produk: 'Products',
    Proyek: 'Projects',
    Galeri: 'Gallery',
    Artikel: 'Articles',
    Kontak: 'Contact',
    'Minta penawaran': 'Request a quote',
    'Lihat katalog': 'Browse catalogue',
    Menu: 'Menu',
    'Tutup menu': 'Close menu',
    'Chat WhatsApp': 'Chat on WhatsApp',
    'Yang kami kerjakan': 'What we do',
    'Di lapangan': 'In the field',
    'Dokumentasi pekerjaan tim kami di rumah sakit.':
        'Our team at work in hospitals.',
    'Lihat galeri': 'View gallery',
    'Tentang kami': 'About us',
    'Profil lengkap': 'Full company profile',
    'Semua layanan': 'All services',
    'Alat kesehatan dan elektromedis untuk rumah sakit dan klinik.':
        'Medical and electromedical equipment for hospitals and clinics.',
    'Katalog online sedang kami lengkapi. Untuk daftar alat dan harga, minta penawaran atau kunjungi toko online kami.':
        'Our online catalogue is still being filled in. For equipment lists and prices, request a quote or visit our online stores.',
    'Dokumentasi proyek sedang kami siapkan. Sementara itu, lihat foto pekerjaan kami di galeri.':
        'Project write-ups are on the way. In the meantime, see our work in the gallery.',
    'Artikel terbaru': 'Latest articles',
    Software: 'Software',
    'Alat kesehatan': 'Medical equipment',
    Semua: 'All',
    'Jenis produk': 'Product type',
    'Coba demo': 'Try the demo',
    'Minta demo atau penawaran': 'Request a demo or quote',
    'Katalog sedang dilengkapi': 'Catalogue coming soon',
    'Untuk daftar alat dan harga, minta penawaran atau kunjungi toko online kami.':
        'For equipment lists and prices, request a quote or visit our online stores.',
    'Dokumentasi proyek segera hadir': 'Project write-ups coming soon',
    'Sementara itu, lihat foto pekerjaan tim kami di galeri.':
        'In the meantime, see our team at work in the gallery.',
    'Artikel pertama segera terbit': 'First article coming soon',
    'Kabar dan tulisan dari tim KMS akan muncul di sini.':
        'News and writing from the KMS team will appear here.',
    'Foto segera hadir': 'Photos coming soon',
    'Dokumentasi pekerjaan tim kami akan muncul di sini.':
        'Photos of our team at work will appear here.',
    'Semua artikel': 'All articles',
    'Penyetelan lampu operasi': 'Adjusting an operating light',
    'Dari pengadaan sampai perawatan rutin, satu tim yang sama menangani alat Anda.':
        'From procurement to routine maintenance, the same team looks after your equipment.',
    Selengkapnya: 'Read more',
    'Produk unggulan': 'Featured products',
    'Semua produk': 'All products',
    'Brand yang kami tangani': 'Brands we handle',
    'Dipercaya oleh': 'Trusted by',
    'Proyek terbaru': 'Recent projects',
    'Semua proyek': 'All projects',
    'Kata mereka': 'What clients say',
    'Alat butuh servis, atau sedang menyiapkan pengadaan?':
        'Equipment due for service, or planning a purchase?',
    'Ceritakan kebutuhan Anda. Tim kami membalas pada jam kerja.':
        'Tell us what you need. Our team replies during office hours.',
    'Isi formulir': 'Fill in the form',
    Kategori: 'Category',
    'Semua kategori': 'All categories',
    'Cari nama, tipe, atau brand': 'Search name, model or brand',
    Cari: 'Search',
    produk: 'products',
    'Belum ada produk yang cocok. Coba kata kunci lain atau hubungi kami, kami bantu carikan.':
        'No matching products yet. Try another keyword or contact us and we will help you find it.',
    'Tanyakan produk ini': 'Ask about this product',
    'Beli di Tokopedia': 'Buy on Tokopedia',
    'Beli di Shopee': 'Buy on Shopee',
    Spesifikasi: 'Specifications',
    'No. izin edar': 'Registration no.',
    Brand: 'Brand',
    Tipe: 'Model',
    'Produk terkait': 'Related products',
    Halaman: 'Page',
    dari: 'of',
    Sebelumnya: 'Previous',
    Berikutnya: 'Next',
    Klien: 'Client',
    Lokasi: 'Location',
    Tahun: 'Year',
    'Profil perusahaan': 'Company profile',
    'Legalitas & sertifikat': 'Licences & certificates',
    'Berlaku sampai': 'Valid until',
    'Lihat dokumen': 'View document',
    'Pertanyaan umum': 'Frequently asked questions',
    'Layanan lain': 'Other services',
    'Hubungi kami': 'Contact us',
    'Minta servis': 'Request service',
    'Kirim pesan dan kami balas pada jam kerja, atau langsung chat lewat WhatsApp.':
        'Send a message and we will reply during office hours, or chat with us directly on WhatsApp.',
    Alamat: 'Address',
    'Jam operasional': 'Office hours',
    Telepon: 'Phone',
    'Buka di Google Maps': 'Open in Google Maps',
    'Lokasi kami': 'Our location',
    Kantor: 'Office',
    'Kunjungi kantor kami pada jam operasional.':
        'Visit our office during business hours.',
    'Peta lokasi kantor': 'Office location map',
    Nama: 'Name',
    'Instansi / rumah sakit': 'Institution / hospital',
    'Nomor HP / WhatsApp': 'Mobile / WhatsApp number',
    Keperluan: 'Purpose',
    Pesan: 'Message',
    'Kirim pesan': 'Send message',
    'Mengirim…': 'Sending…',
    'Permintaan penawaran': 'Quotation request',
    'Servis / perbaikan': 'Service / repair',
    Konsultasi: 'Consultation',
    Lainnya: 'Other',
    'Produk yang ditanyakan': 'Product in question',
    'Sebutkan merek, tipe alat, jumlah, atau kendala yang dialami.':
        'Mention the brand, model, quantity, or the problem you are having.',
    'Belum ada artikel.': 'No articles yet.',
    'Belum ada foto.': 'No photos yet.',
    'Belum ada proyek yang dipublikasikan.': 'No published projects yet.',
    'Ikuti kami': 'Follow us',
    'Belanja online': 'Shop online',
    'Semua hak dilindungi.': 'All rights reserved.',
    Pengalaman: 'Experience',
    Bahasa: 'Language',
    'Langsung ke konten': 'Skip to content',
} as const;

export type TranslationKey = keyof typeof en;

/** Teks antarmuka. Kunci = teks Bahasa Indonesia; konten dari dashboard sudah diterjemahkan di server. */
export function useT() {
    const { locale } = usePage().props;

    return {
        locale,
        t: (key: TranslationKey) => (locale === 'en' ? en[key] : key),
        lp: (path: string) => localePath(locale, path),
    };
}
