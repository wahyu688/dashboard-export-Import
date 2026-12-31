<?php

namespace App\Exceptions;

use DomainException;

/** Pelanggaran aturan verifikasi data; pesannya aman ditampilkan ke pengguna. */
class TradeRuleException extends DomainException {}
