# Basile

Plugin SPIP 4 : un assistant IA qui répond uniquement à partir des articles publiés sur le site, cite les articles consultés et le dit quand il ne trouve rien.

Créé pour le projet CCN, il s'adapte à toute documentation hébergée dans SPIP. Son préfixe technique est `ccn_chatbot`.

## Fonctionnement

1. Une personne autorisée pose sa question dans le widget.
2. Le serveur vérifie le jeton SPIP, les droits et le quota quotidien.
3. Basile cherche les passages les plus proches de la question (embeddings), ou à défaut les articles contenant ses mots.
4. Le fournisseur IA choisi rédige la réponse à partir de ces seuls extraits.

Le navigateur n'appelle jamais directement l'API IA.

Fournisseurs : Albert API, OpenAI, Anthropic, Mistral, Ollama ou toute API compatible OpenAI.

## Installation

Prérequis : SPIP 4.0, PHP 8.0, extensions `mbstring` et `curl`.

1. Installer le plugin : `git clone https://github.com/PoongalOO/basile plugins/auto/ccn-chatbot`
2. L'activer dans la gestion des plugins.
3. Le configurer dans `ecrire/?exec=configurer_ccn_chatbot` (réservé aux webmestres).
4. Cliquer sur « Reindexer maintenant ».

## Accès et données

- Le widget est réservé aux administrateurs, restreints compris, et aux auteurs listés dans la configuration.
- La question et les extraits d'articles sont envoyés au fournisseur IA choisi. Avec Ollama en local, ils restent sur le serveur.
- Les échanges sont journalisés sans adresse IP et supprimés après 90 jours.
- Les clés API sont stockées en clair dans la table `spip_meta`.

## Tests

```bash
composer test
```

## Documentation

Configuration détaillée, architecture et historique des versions : [CONTRIB.md](CONTRIB.md).

## Licence

GPL 3.0 ou ultérieure : voir [LICENSE](LICENSE).
