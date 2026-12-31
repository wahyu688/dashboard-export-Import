<?php

namespace App\Exceptions;

use RuntimeException;

/** Layanan AI tidak bisa dipakai. Pesannya aman ditampilkan ke pengguna. */
class AiUnavailableException extends RuntimeException {}
