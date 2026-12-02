MicrosoftConnection plugin for LABO
===================================

Adds a "Sign in with Microsoft" button above the LABO login form. The button
sends the user to the sign-in page of your Microsoft Entra ID (Azure AD)
tenant; a user already signed in to Microsoft on this computer comes back
without typing anything and is directly in LABO.

The Microsoft account only opens an EXISTING LABO account: its e-mail address
(claim email, otherwise preferred_username / UPN) must be the username of a
line of the users table. No account is created. The LABO e-mail code
(two_factors_authentication) is not asked: Microsoft does the authentication,
use its multi-factor authentication / conditional access in the tenant.


Requirements
------------

- LABO with the plugin hooks index_request.php (in index.php) and
  connect_top.php (in account/pages/connect.php), present since commit
  0a6598d. Check with:

	grep -n "runPlugins('index_request.php')" index.php
	grep -n "runPlugins('connect_top.php')" account/pages/connect.php

- PHP with the curl and openssl extensions (php -m).
- HTTPS for the site (Microsoft accepts http:// only for localhost).


Installation
------------

1. Copy the folder MicrosoftConnection into the plugins/ folder of LABO:

	plugins/MicrosoftConnection/

   Nothing else in LABO is changed: the texts (lang/), the button and the
   sign-in code are all in this folder. Keep its .htaccess (the folder is
   closed to the web).

2. Register the application in the Entra admin center (entra.microsoft.com)
   > App registrations > New registration:
   - supported account types: accounts in this organizational directory only;
   - redirect URI, platform Web: the root url of LABO, exactly, with the
     final slash, e.g. https://labo.example.org/
   Copy from the Overview page:
   - Application (client) ID
   - Directory (tenant) ID
   Then Certificates & secrets > New client secret: copy its Value at once
   (it is shown only once).
   API permissions: Microsoft Graph delegated openid, profile, email (the
   default User.Read permission can stay).

3. Write the tenant parameters as server variables, like the database ones
   (never in the project files). Apache virtual host:

	SetEnv MS_TENANT_ID "directory-tenant-id-guid"
	SetEnv MS_CLIENT_ID "application-client-id-guid"
	SetEnv MS_CLIENT_SECRET "client-secret-value"
	# optional:
	SetEnv MS_REDIRECT_URI "https://labo.example.org/"
	SetEnv MS_DOMAIN_HINT "example.org"

   PHP-FPM pool instead:

	env[MS_TENANT_ID] = directory-tenant-id-guid
	env[MS_CLIENT_ID] = application-client-id-guid
	env[MS_CLIENT_SECRET] = client-secret-value

   - MS_TENANT_ID must be the GUID of the tenant ("common" and
     "organizations" are refused: they would accept accounts of any tenant).
   - MS_REDIRECT_URI must be exactly the redirect URI of step 2. It is
     recommended; without it the url is built from the request.
   - MS_DOMAIN_HINT skips Microsoft's account picker for that domain.

4. Check and reload the web server:

	sudo apachectl configtest
	sudo systemctl reload apache2

5. Check that each user who signs in with Microsoft has a LABO account whose
   username is their Microsoft e-mail address.

6. Open the LABO login page: the button is above the form.


Uninstall / switch off
----------------------

Remove the server variables (the button disappears) or the folder
plugins/MicrosoftConnection.


Troubleshooting
---------------

- No button: a variable is missing or not a valid GUID, or the web server was
  not reloaded.
- Microsoft shows an error about the redirect URI (AADSTS50011): the redirect
  URI in Entra ID and MS_REDIRECT_URI (or the url of the site) differ.
- "No LABO account matches this Microsoft account": the e-mail address is not
  a username of the users table, or the account is refused
  (must_be_validated = 2).
- "Your LABO account has no access yet": the account exists but none of its
  roles exists in the roles table (e.g. the old default "me"): give it a role
  in Utilisateurs.
- Every failed sign-in empties the session (nothing is kept from it); only
  the message is shown once on the login panel.
- "Sign-in with Microsoft failed": the reason is in logs/auth.log (Microsoft
  error code, never the tokens).


Maintenance
-----------

Client secrets expire (at most 24 months): create a new secret in Entra ID
and update MS_CLIENT_SECRET before the expiry date.


Files
-----

	.htaccess          closes the folder to the web
	readme.txt         this file
	ms_functions.php   configuration, sign-in url, token request, checks, texts
	index_request.php  hook of index.php: start of the sign-in and answer of Microsoft
	connect_top.php    hook of the login panel: button and messages
	lang/xx.json       texts of the plugin (en, fr, de)


Security notes
--------------

- OpenID Connect authorization code flow with PKCE (S256), state and nonce.
- The id token comes directly from Microsoft's token endpoint over a verified
  TLS connection (OpenID Connect Core 3.1.3.7); its claims are checked:
  issuer, tenant (tid), audience (client id), nonce, expiry.
- A sign-in must be completed within 10 minutes and can be used only once.
- A new session id is created when the user is connected.
