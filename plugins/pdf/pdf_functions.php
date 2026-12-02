<?php
// files of tmp/ made by this plugin: 0_12345678_1738595676_<random>.pdf (older files have no random part)
const PLUGIN_PDF_NAME = '/^\d+_\d+_\d+(_[0-9a-f]{32})?\.pdf$/D';

// remove the PDFs that were not downloaded within $max_age seconds
function plugin_pdf_clean ($dir, $max_age = 300) {
	foreach (scandir($dir) ?: [] as $f) {
		if (preg_match(PLUGIN_PDF_NAME, $f) && is_file($dir . '/' . $f) && filemtime($dir . '/' . $f) < time() - $max_age) {
			@unlink($dir . '/' . $f);
		}
	}
}

// a PDF can only be downloaded from the session that created it
function plugin_pdf_owned ($file, $session) {
	return is_string($file) && preg_match(PLUGIN_PDF_NAME, $file) === 1
		&& isset($session['plugin_pdf_files']) && is_array($session['plugin_pdf_files'])
		&& in_array($file, $session['plugin_pdf_files'], true);
}
