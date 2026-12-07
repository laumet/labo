<?php
// plugin school, end of the page (runPlugins('scripts.php'), modules/labo_page.php): the directory of the persons
// (module Persons, page_persons.php): a square or the select asks the page of the person (plugin_from_labo_swap.php,
// job open_person) and opens it in a splash that can be reduced to the dock (modules/js/module_splash.js); the boxes
// open or closed stay so for the session
?>
<style>
	.school_dir { display: flex; flex-direction: column; gap: 1rem; max-width: 90rem; }
	.school_dir_select { max-width: 30rem; padding: 0.4rem; font-size: 1.1rem; }
	.school_dir_box { border: 1px solid var(--second); border-radius: var(--pad); background: var(--bg); }
	.school_dir_box > summary { padding: 0.6rem 1rem; font-size: 1.3rem; font-weight: bolder; cursor: pointer; }
	.school_dir_count { display: inline-block; min-width: 1.6rem; margin-left: 0.4rem; padding: 0 0.4rem; border-radius: 1rem; background: var(--second); color: var(--light); font-size: 0.9rem; text-align: center; }
	.school_dir_squares { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: 0.5rem; padding: 0 1rem 1rem; }
	.school_dir_person { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.15rem; aspect-ratio: 1 / 0.7; padding: 0.4rem;
		border: 1px solid var(--second); border-radius: var(--pad); background: var(--light); color: var(--dark); cursor: pointer; overflow: hidden; text-align: center; }
	.school_dir_person:hover, .school_dir_person:focus-visible { background: var(--second); color: var(--light); }
	.school_dir_person.busy { opacity: 0.4; cursor: progress; }
	.school_dir_last { font-weight: bolder; text-transform: uppercase; overflow-wrap: anywhere; }
	.school_dir_first { overflow-wrap: anywhere; }
</style>
<script>
(function () {
	function schoolOpenPerson (box, person, el) {
		if (el && el.classList.contains('busy')) { return; }
		if (el) { el.classList.add('busy'); }
		let f = new FormData();
		f.append('to_do', 'plugin_job');
		f.append('plugin', 'school');
		f.append('plugin_job', 'open_person');
		f.append('person', person);
		f.append('box', box);
		let done = () => { if (el) { el.classList.remove('busy'); } };
		ajaxPost(labSwapUrl, f, function (r) {
			done();
			if (r == 'ko-not_logged') { window.location.href = ''; return; }
			if (r.substr(0, 3) != 'ok-') { throwMessage(r.substr(3)); return; }
			let res = null;
			try { res = JSON.parse(r.substr(3)); } catch (e) { return; }
			labPageSplashOpen(res);
		}, false, done);
	}
	labOn('click', '.school_dir_person', (el) => { schoolOpenPerson(el.dataset.box, el.dataset.person, el); });
	labOn('change', '.school_dir_select', (el) => {
		let v = el.value.split(':');
		el.value = '';
		if (v.length == 2) { schoolOpenPerson(v[0], v[1], null); }
	});
	// boxes open or closed: remembered for the session (the content is loaded again with the page)
	document.addEventListener('toggle', (e) => {
		let d = e.target;
		if (!d.classList || !d.classList.contains('school_dir_box')) { return; }
		try { sessionStorage.setItem('school_dir_' + d.dataset.box, d.open ? '1' : '0'); } catch (err) {}
	}, true);
	new MutationObserver(() => {
		document.querySelectorAll('.school_dir_box:not([data-set])').forEach(d => {
			d.setAttribute('data-set', '');
			try { d.open = sessionStorage.getItem('school_dir_' + d.dataset.box) === '1'; } catch (err) {}
		});
	}).observe(document.body, {'childList': true, 'subtree': true});
})();
</script>
