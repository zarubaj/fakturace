<?php

// make docs: relativní odkazy a obrázky v docs/**/*.md musí vést na existující soubory

declare(strict_types=1);

$root = dirname(__DIR__);
$broken = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/docs', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
	if ($file->getExtension() !== 'md') {
		continue;
	}
	preg_match_all('~!?\[[^\]]*\]\(([^)\s]+)\)~', (string) file_get_contents($file->getPathname()), $m);
	foreach ($m[1] as $link) {
		if (preg_match('~^(https?:|mailto:|#)~', $link)) {
			continue;
		}
		$target = dirname($file->getPathname()) . '/' . rawurldecode(explode('#', $link)[0]);
		if (!file_exists($target)) {
			$broken[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . $link;
		}
	}
}
echo $broken === [] ? "Odkazy v docs/ jsou v pořádku.\n" : "Nefunkční odkazy:\n" . implode("\n", $broken) . "\n";
exit($broken === [] ? 0 : 1);
