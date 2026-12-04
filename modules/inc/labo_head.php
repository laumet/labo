<?php
include __DIR__ . '/../../inc/head_basis_start.php';
?>
		<title><?php echo labo_brand_html('name'); ?></title>
		
		<base href="<?php echo labo_url('modules/'); ?>">

		<link rel="stylesheet" href="../css/labo_basis.css?a=0">
		<link rel="stylesheet" href="css/main.css?a=16">
		<link rel="stylesheet" href="<?php echo labo_brand_url('colors_labo.css'); ?>">
		<?php echo labo_user_settings_css(); ?>


		<script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
		<script src="third_party/quill/quill-image-resize-module/quill-resize-module.min.js"></script>
		<script src="js/generator-display-editor.js?a=6"></script>
<?php
include __DIR__ . '/../../inc/head_basis_end.php';
?>