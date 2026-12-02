Branding: everything to change for a new project
=================================================

1. branding.json     name, description, contact e-mail, logo file names, colors
                     of the installed app
2. logo.svg          logo of the menu (light background)
   logo_login.svg    white logo, for a dark login page (the login page now uses
                     logo.svg: see logo_login in branding.json)
3. icons/            replace the files, keep their names and sizes:
                       favicon.ico
                       favicon-16x16.png             16 x 16
                       favicon-32x32.png             32 x 32
                       apple-touch-icon.png          180 x 180
                       android-chrome-192x192.png    192 x 192
                       android-chrome-512x512.png    512 x 512
4. colors_login.css  colors of the login page
   colors_labo.css   colors of LABO, once logged in

To use a PNG logo: put it in this folder and write its name in branding.json.

Texts: {name} in lang/*.json is replaced by the name of branding.json.

To reuse a brand: copy this whole folder into the other project.
