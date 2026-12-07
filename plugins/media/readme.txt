Media library
=============

An installable Labo plugin for a standalone audio/video library and personal
playlists. Install it from Plugins (super-admin), then use Modules and rights
to grant the Media library page to the roles that should use it.

All authenticated users can upload private media and create their own
playlists. Admins (ad) and super-admins (sa) can upload shared media for
everyone and set the number of licensed simultaneous uses. That copy count is
a school-wide playback limit; the plugin does not take payments or verify
external purchases. Private uploads have one simultaneous use for their owner.

Playback is protected by short-lived, per-user reservations. A media row is
locked while a reservation is created so simultaneous starts cannot exceed
the configured copy count. The browser refreshes its reservation during
playback and releases it on pause or stop; an abandoned reservation expires
after 90 seconds. Audio/video is served through the authenticated file
endpoint with byte-range support, not through a public media URL.

Supported file extensions: mp3, m4a, aac, ogg, oga, opus, wav, webm, mp4,
m4v, ogv and mov. The web server's PHP upload limits also apply. Course-page
integration is not included; this version provides the standalone library and
player.
