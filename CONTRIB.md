# Basile — assistant IA documentaire pour SPIP

Plugin SPIP 4 intégrant un chatbot IA strictement limité à la documentation d'un projet. Conçu pour le projet CCN (Convention Collective Nationale), il est adaptable à n'importe quel corpus documentaire hébergé dans SPIP.

Le chatbot répond uniquement à partir des articles publiés dans les rubriques configurées. Si aucune information pertinente n'est trouvée, il refuse de répondre plutôt que d'inventer.

---

## Fonctionnalités

### Fournisseurs IA supportés

- **Albert API** — service IA du gouvernement français (API Etalab), souverain et gratuit pour les administrations
- **OpenAI** — GPT-4o, GPT-4o-mini et autres modèles OpenAI
- **Anthropic** — Claude Sonnet, Claude Haiku
- **Mistral AI** — mistral-small, mistral-large et autres
- **API compatible OpenAI** — LM Studio, vLLM, Groq, Together AI, ou tout service exposant `/v1/chat/completions`
- **Ollama** — modèles locaux (Llama, Mistral, Gemma…)

### Recherche documentaire

- **Recherche vectorielle** (embeddings) : encode articles et questions en vecteurs denses, sélectionne les passages les plus proches par similarité cosinus — compatible avec tout service exposant `/v1/embeddings` (Albert/BAAI/bge-m3, OpenAI text-embedding-3-small, Mistral Embed, Ollama nomic-embed-text…)
- **Recherche par mots-clés** (fallback) : scoring pondéré par champ — titre (×5), chapo (×3), texte (×1)
- **Index documentaire dédié** (`spip_basile_index`) : version nettoyée et pré-calculée de chaque article, mise à jour automatiquement à chaque modification via le pipeline `post_edition`
- **Périmètre configurable** : une ou plusieurs rubriques racines, les sous-rubriques sont incluses automatiquement

### Sécurité

- Le navigateur n'appelle jamais directement l'API IA : tout transit par une action AJAX vérifiée côté serveur
- Vérification du jeton d'action SPIP à chaque requête
- Droits gérés par `autoriser()` : webmestres + administrateurs + liste d'auteurs configurables
- Quota quotidien par auteur
- Longueur maximale des questions
- Seuls les articles que la personne peut lire sont transmis à l'IA (articles postdatés et accès restreint respectés)

### Interface

- Widget FAB (bouton flottant) injecté en pied de page pour les auteurs autorisés
- Réponses affichées en texte, avec le gras et les titres Markdown mis en forme ; le HTML n'est jamais interprété
- Affichage des sources utilisées (titre et lien vers les articles retenus)
- Journalisation de chaque échange (question, réponse, fournisseur, statut), supprimée automatiquement après 90 jours

### Administration

- Formulaire de configuration dans l'espace privé SPIP (`Configuration → Basile`)
- Réindexation manuelle depuis l'interface d'administration, avec statistiques détaillées
- Mode test sans appel IA réel (liste les contextes retenus)

---

## Prérequis

- SPIP 4.0 ou supérieur
- PHP 8.0 ou supérieur
- Extension PHP `json`, `mbstring`, `curl` (recommandée : sans elle, le timeout configuré n'est pas appliqué)
- Un accès à au moins un fournisseur IA (voir liste ci-dessus)

---

## Installation

Déposer le plugin dans un dossier `basile` de `plugins/auto/` de votre site SPIP, puis activer le plugin depuis `Gestion des plugins`.

SPIP crée automatiquement les deux tables nécessaires lors de l'activation :

- `spip_basile_logs` — historique des échanges
- `spip_basile_index` — index documentaire nettoyé

---

## Configuration

Accéder à `Espace privé → Configuration → Basile`.

### Fournisseur IA

Choisir le fournisseur dans la liste déroulante. Chaque fournisseur affiche ses propres champs :

**Albert API** (recommandé pour les projets publics français)

```
URL     : https://albert.api.etalab.gouv.fr/v1/chat/completions
Clé API : (obtenir sur albert.api.etalab.gouv.fr)
Modèle  : mistralai/Ministral-3-8B-Instruct-2512
          (ou tout autre modèle disponible sur votre compte Albert)
```

**OpenAI**

```
Clé API : sk-...
Modèle  : gpt-4o-mini  (ou gpt-4o, gpt-4-turbo…)
```

**Anthropic**

```
Clé API : sk-ant-...
Modèle  : claude-haiku-5-5  (ou claude-sonnet-4-5…)
```

**Mistral AI**

```
Clé API : (obtenir sur console.mistral.ai)
Modèle  : mistral-small-latest
```

**API compatible OpenAI** (LM Studio, Groq, vLLM, Together AI…)

```
URL     : http://localhost:1234/v1/chat/completions
Clé API : (obligatoire : saisir une valeur quelconque pour LM Studio local)
Modèle  : (identifiant du modèle chargé)
```

**Ollama** (local)

```
URL    : http://127.0.0.1:11434/api/chat
Modèle : llama3.1  (ou gemma3, mistral, phi4…)
```

Les clés API sont stockées en clair dans la table `spip_meta` (attention aux sauvegardes de la base) et ne sont jamais réaffichées dans le formulaire. Laisser le champ vide lors d'un enregistrement conserve la clé existante.

### Recherche vectorielle (optionnel)

La recherche vectorielle améliore significativement la qualité des résultats en comprenant le sens de la question plutôt que de chercher des mots exacts. Elle nécessite un service d'embeddings séparé.

```
URL du service  : https://albert.api.etalab.gouv.fr/v1/embeddings
Clé API         : (même clé que pour le chat Albert)
Modèle          : BAAI/bge-m3
Seuil           : 0.3  (articles en dessous de ce score ignorés)
```

Exemples pour d'autres fournisseurs :

| Fournisseur | URL | Modèle |
|---|---|---|
| OpenAI | `https://api.openai.com/v1/embeddings` | `text-embedding-3-small` |
| Mistral | `https://api.mistral.ai/v1/embeddings` | `mistral-embed` |
| Ollama (local) | `http://localhost:11434/v1/embeddings` | `nomic-embed-text` |

Laisser l'URL vide désactive la recherche vectorielle : le plugin utilise alors la recherche par mots-clés.

Après avoir configuré les embeddings, cliquer **Réindexer maintenant** pour lancer le calcul des vecteurs de tous les articles. Les nouveaux articles et modifications sont vectorisés automatiquement.

Le calcul se fait en tâche de fond, par lots de 10 secondes, grâce à la file de tâches de SPIP. Celle-ci avance avec les visites du site. Après 3 échecs consécutifs, le calcul s'arrête, puis reprend dans l'heure. Pour changer la durée des lots, dans `config/mes_options.php` :

```php
define('_BASILE_EMBEDDINGS_SECONDES', 5);
```

Tant que son vecteur n'est pas calculé, un article n'est pas trouvé par la recherche vectorielle.

### Périmètre documentaire

`IDs des rubriques à utiliser` : liste d'identifiants SPIP séparés par des virgules. Les sous-rubriques sont incluses automatiquement. Laisser vide pour couvrir tous les articles publiés du site.

### Limites

| Paramètre | Défaut | Description |
|---|---|---|
| Timeout API | 20 s | Délai maximum pour l'appel au fournisseur IA |
| Longueur max. des questions | 1 000 car. | Les questions plus longues sont refusées |
| Nombre de contextes | 6 | Passages (recherche vectorielle, 3 au plus par article) ou articles (mots-clés) fournis à l'IA comme contexte |
| Score minimum | 1 | Seuil de pertinence pour la recherche par mots-clés |
| Articles analysés max. | 500 | Limite le corpus scanné par la recherche par mots-clés |
| Quota quotidien | 50 | Requêtes par auteur par jour, échecs compris |

### Auteurs autorisés

Par défaut, le widget est visible pour les webmestres et les administrateurs. Pour autoriser d'autres auteurs, saisir leurs IDs SPIP dans le champ `IDs des auteurs explicitement autorisés`.

---

## Indexation des articles

L'index documentaire est maintenu automatiquement :

- **Lors d'une modification** : le pipeline `post_edition` détecte chaque enregistrement d'article et met à jour ou supprime l'entrée d'index (publication, dépublication, suppression, hors périmètre)
- **À la demande** : le bouton `Réindexer maintenant` reconstruit l'index complet, supprime les entrées obsolètes, et programme le calcul des embeddings manquants

Le formulaire d'administration affiche en temps réel :

```
8 / 8 articles indexés — Dernière indexation : 28/06/2026 20:36 | 8/8 embeddings (BAAI/bge-m3)
```

---

## Utilisation

Le widget apparaît automatiquement en bas à droite des pages publiques pour les auteurs connectés autorisés. Il se présente sous forme d'un bouton flottant (FAB) qui ouvre une fenêtre de conversation.

La réponse affiche :

- Le texte généré par l'IA
- Les articles consultés : titres des articles fournis à l'IA, cliquables

Si aucun article pertinent n'est trouvé, le chatbot répond :

> _Là, je sèche : je n'ai rien trouvé là-dessus dans la documentation._

---

## Architecture technique

### Flux d'une requête

```
Navigateur
  → POST action/basile_question (jeton SPIP + vérification autoriser())
    → basile_rechercher_contextes()
        → si embeddings configurés : recherche vectorielle (cosine similarity)
        → sinon : recherche par mots-clés avec index documentaire
    → basile_appeler_ia()
        → dispatch selon provider : Albert/OpenAI/Anthropic/Mistral/Ollama
        → réponse JSON : {reponse, sources}
  → affichage de la réponse et des articles consultés dans le widget
```

### Tables SQL créées

**`spip_basile_index`**

| Colonne | Type | Description |
|---|---|---|
| `id_article` | bigint | Clé unique |
| `id_rubrique` | bigint | Pour le filtrage vectoriel |
| `titre_index` | text | Titre nettoyé (sans balises SPIP) |
| `chapo_index` | text | Chapo nettoyé |
| `texte_index` | longtext | Corps nettoyé |
| `texte_complet` | longtext | Texte complet pour les extraits |
| `hash_contenu` | varchar(40) | SHA1 pour détecter les changements |
| `embedding` | mediumtext | Passages en JSON : début, longueur et vecteur (NULL si non généré) |
| `modele_embedding` | varchar(200) | Modèle utilisé (invalidation si changement) |
| `date_index` | datetime | Date de dernière indexation |

**`spip_basile_logs`**

| Colonne | Description |
|---|---|
| `question` | Question posée |
| `reponse` | Réponse générée |
| `provider` | Fournisseur utilisé |
| `statut` | `ok`, `refus`, `erreur` |
| `date_creation` | Horodatage |

Les échanges de plus de 90 jours sont supprimés chaque jour par le cron de SPIP. Pour changer cette durée, dans `config/mes_options.php` :

```php
define('_BASILE_LOGS_JOURS', 30);
```

### Droits

```php
autoriser('utiliser', 'basile')   // accès au widget et à l'action AJAX
autoriser('configurer', 'basile') // accès au formulaire de configuration
```

### Prompt système

Le prompt système contraint strictement le comportement de l'IA :

```
Tu es Basile, l'assistant IA du site "Nom du site".
Tu dois d'abord chercher la reponse dans les contextes fournis.
Reponds uniquement avec les informations presentes dans ces contextes.
Une definition, une equivalence de sigle comme 'ABC = ...', un titre ou une phrase du contexte sont des elements suffisants pour repondre.
Ne refuse que si aucun contexte fourni ne contient d'element utile pour la question.
Si tu dois refuser, reponds exactement : "Là, je sèche : je n'ai rien trouvé là-dessus dans la documentation."
N'invente rien. Ne reponds pas aux questions generales. Reponds en francais.
```

---

## Mode test

Activer `Mode test sans appel IA` dans la configuration pour valider la chaîne sans consommer de tokens. Le widget affiche alors la liste des articles retenus par la recherche, ce qui permet de vérifier que l'indexation et le périmètre documentaire sont corrects.

---

## Changelog

### 1.6.2
- Widget : gras et titres Markdown des réponses mis en forme, texte aligné à gauche quel que soit le squelette
- Configuration : accents rétablis dans les libellés, icône affichée dans le menu

### 1.6.1
- Désinstallation : la configuration est supprimée, clés API comprises
- Textes et consignes envoyées à l'IA : plus de mention du projet CCN, le nom du site SPIP est utilisé

### 1.6.0
- Embeddings calculés en tâche de fond : enregistrer un article ou réindexer n'attend plus l'API
- Reprise automatique toutes les heures des embeddings manquants
- Un embedding calculé pendant la modification d'un article n'est plus enregistré

### 1.5.0
- Préfixe technique `basile`, à la place de `ccn_chatbot`
- Articles postdatés ou en accès restreint exclus des réponses
- Anthropic : réponses avec bloc de réflexion prises en charge, Claude Haiku 5.5 par défaut
- Échecs du service IA journalisés et comptés dans le quota
- Widget : longueur maximale configurée respectée, message clair si le serveur ne répond pas correctement
- Indexation possible hors d'une page SPIP (script, import) : bibliothèques de texte chargées explicitement
- Recherche par mots-clés allégée : les textes de l'index ne sont plus nettoyés à chaque question

### 1.4.0
- Journaux supprimés après 90 jours, adresse IP plus enregistrée
- Recherche vectorielle par passages : tout l'article est couvert, plus seulement ses 4 000 premiers caractères
- Articles consultés affichés sous la réponse, avec leurs liens
- Cliquer « Réindexer maintenant » après la mise à jour : les anciens embeddings sont ignorés

### 1.3.1
- Le plugin s'appelle désormais Basile
- Extraits découpés en caractères : plus de requête vide à cause d'un accent coupé
- Recherche vectorielle : passage pertinent de 2 000 caractères au lieu du début de l'article
- Timeout configuré réellement appliqué aux appels IA (cURL)
- Seuil d'embedding par défaut accepté par le formulaire de configuration
- CSS et JS du widget insérés hors du cache des pages
- Embedding invalidé dès que le contenu d'un article change

### 1.3.0
- Recherche vectorielle par embeddings (similarité cosinus)
- Support de tout service `/v1/embeddings` compatible OpenAI
- Nouvelles colonnes `id_rubrique`, `embedding`, `modele_embedding` dans l'index
- Invalidation automatique des embeddings si le contenu change

### 1.2.0
- Indexation automatique des articles via le pipeline `post_edition`
- Formulaire de réindexation manuelle avec statistiques
- Support d'OpenAI, Anthropic, Mistral et API compatible OpenAI générique

### 1.1.0
- Index documentaire dédié `spip_basile_index`
- Scoring pondéré par champ (titre, chapo, texte)
- Quota quotidien par auteur

### 1.0.0
- Version initiale : Albert API + Ollama, widget FAB, journalisation
