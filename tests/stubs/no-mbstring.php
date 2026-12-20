<?php declare(strict_types=1);

namespace Adawolfa\ISDOC\X;

/** Shadows the global function within the library namespace, pretending the mbstring extension is missing. */
function function_exists(string $function): bool
{
	return !str_starts_with($function, 'mb_') && \function_exists($function);
}