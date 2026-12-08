<?php

namespace App\Support;

use RuntimeException;

/** Chrome tidak ada, mati, atau tidak menghasilkan PDF. Ditangkap di bootstrap/app.php menjadi halaman "PDF belum bisa dibuat", bukan error 500. */
final class PdfFailed extends RuntimeException {}
