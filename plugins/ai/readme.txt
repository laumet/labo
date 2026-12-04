AI plugin for LABO
==================

Gives the assist services of LABO (see "Assist services" in the readme.txt of
LABO) with any OpenAI-compatible chat completions API, e.g. Infomaniak AI
Tools:
- translate: translate buttons of the language fields;
- generate: the input ai (a field filled from a prompt).

No database row, nothing to install: the plugin is active when its folder is
present AND the three variables below are set. Without them it does nothing
and the translate buttons stay hidden.


Configuration (environment variables of the server)
---------------------------------------------------

Never write the token in a file of the project: set it where the DB_*
variables are set (Apache virtual host or PHP-FPM pool, see the readme.txt of
LABO), then restart / reload the server.

	AI_API_URL    full URL of the chat completions endpoint (https only)
	AI_API_TOKEN  token of the API (sent as "Authorization: Bearer ...")
	AI_MODEL      name of the model
	AI_TIMEOUT    optional, seconds (default 20, at most 120)

Apache:

	SetEnv AI_API_URL "https://api.infomaniak.com/2/ai/PRODUCT_ID/openai/v1/chat/completions"
	SetEnv AI_API_TOKEN "PASTE_YOUR_TOKEN"
	SetEnv AI_MODEL "mistralai/Mistral-Small-4-119B-2603"

PHP-FPM pool:

	env[AI_API_URL] = https://api.infomaniak.com/2/ai/PRODUCT_ID/openai/v1/chat/completions
	env[AI_API_TOKEN] = PASTE_YOUR_TOKEN
	env[AI_MODEL] = mistralai/Mistral-Small-4-119B-2603


Infomaniak AI Tools
-------------------

- token: Infomaniak manager > API tokens, with the scope of AI Tools;
- PRODUCT_ID: number of your AI Tools product, given by

	curl -H "Authorization: Bearer $TOKEN" https://api.infomaniak.com/1/ai

  (field product_id);
- models of your product:

	curl -H "Authorization: Bearer $TOKEN" https://api.infomaniak.com/2/ai/PRODUCT_ID/openai/v1/models

  for short texts of the interface in en / fr / de,
  mistralai/Mistral-Small-4-119B-2603 is a good choice (not beta).

Another provider: any API answering in the OpenAI format
(choices[0].message.content) works, only the three variables change.


How it works
------------

assist_provider.php registers labo_ai_translate (service translate) and
labo_ai_generate (service generate). Generate asks the model for the content
of the field only, in the language of the page, as one line (text), plain
text paragraphs (textarea) or a number.
Translate:
One call per click: the text and the languages wanted, the model answers a
JSON object {"en": "...", "de": "..."}. Placeholders ({name}, %s), HTML tags
and line breaks are kept. The rights, the limits and the logs (never the
texts, never the token) are done by LABO (modules/inc/assist.php).
Errors of the API (bad token, timeout...) are written in the log channel
plugin ("Assist call failed.") and the user sees a short message.
