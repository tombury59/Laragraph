<a id="readme-top"></a>

[![Contributors][contributors-shield]][contributors-url]
[![Forks][forks-shield]][forks-url]
[![Stargazers][stars-shield]][stars-url]
[![Issues][issues-shield]][issues-url]
[![MIT License][license-shield]][license-url]

<br />
<div align="center">
  <a href="https://github.com/tombury59/Laragraph">
    <img src="https://raw.githubusercontent.com/tombury59/Laragraph/main/images/logo.png" alt="Logo" width="80" height="80">
  </a>

  <h3 align="center">LaraGraph</h3>

  <p align="center">
    Visualisez dynamiquement le schéma de votre base Laravel via les relations Eloquent.
    <br />
    <a href="https://github.com/tombury59/Laragraph"><strong>Explorer la doc »</strong></a>
    <br />
    <br />
    <a href="https://github.com/tombury59/Laragraph">Voir la Démo</a>
    &middot;
    <a href="https://github.com/tombury59/Laragraph/issues">Signaler un Bug</a>
    &middot;
    <a href="https://github.com/tombury59/Laragraph/issues">Demander une Feature</a>
  </p>
</div>

<details>
  <summary>Table des matières</summary>
  <ol>
    <li>
      <a href="#about-the-project">À propos du projet</a>
      <ul>
        <li><a href="#built-with">Développé avec</a></li>
      </ul>
    </li>
    <li>
      <a href="#getting-started">Démarrage</a>
      <ul>
        <li><a href="#prerequisites">Prérequis</a></li>
        <li><a href="#installation">Installation</a></li>
      </ul>
    </li>
    <li><a href="#usage">Utilisation</a></li>
    <li><a href="#roadmap">Roadmap</a></li>
    <li><a href="#contributing">Contribution</a></li>
    <li><a href="#license">Licence</a></li>
    <li><a href="#contact">Contact</a></li>
  </ol>
</details>

## About The Project

[![LaraGraph Screen Shot][product-screenshot]](https://github.com/tombury59/Laragraph)

LaraGraph est un **outil de développement** (conçu exclusivement pour l'environnement `local`) qui génère un graphe interactif (2D/3D) de vos modèles Eloquent et de leurs relations.

Pourquoi utiliser LaraGraph :
* **Clarté immédiate :** Comprenez visuellement un domaine complexe avec des dizaines de tables.
* **Optimisation :** Détectez les zones "chaudes" (problèmes N+1) et naviguez dans les dépendances.
* **Productivité :** Inspectez les colonnes et les données réelles sans quitter votre navigateur.

<p align="right">(<a href="#readme-top">retour en haut</a>)</p>

### Built With

* [![Laravel][Laravel.com]][Laravel-url]
* [![PHP][PHP.net]][PHP-url]
* **Cytoscape.js** (pour le moteur de graphe)

<p align="right">(<a href="#readme-top">retour en haut</a>)</p>

## Getting Started

### Prerequisites

* PHP >= 8.1
* Laravel 10 / 11 / 12
* Composer

### Installation

1. Installez le package via composer (en mode dev)

   ```sh
   composer require --dev tomb/laragraph
   ```

2. Publiez les assets et la configuration

   ```sh
   php artisan vendor:publish --tag=laragraph-config
   php artisan vendor:publish --tag=laragraph-assets
    ```

3. Vérifiez que votre environnement est bien en local dans votre fichier .env.

### Usage

Une fois installé, démarrez votre serveur :

```sh
php artisan serve
```

Ensuite, ouvrez votre navigateur et accédez à :

```http://localhost:8000/laragraph
```

### Fonctionnalités principales

* **Graphe interactif :** Zoom, déplacement, et exploration des relations.
* **Détails à la volée :** Cliquez sur une table pour voir ses colonnes et les données réelles.
* **Détection des problèmes N+1 :** Les relations problématiques sont mises en évidence pour une optimisation rapide.
* **Personnalisation :** Configurez les couleurs, les types de relations à afficher, et plus encore via le fichier de configuration.

## Roadmap

- [x] V1 — Graphe statique + relations de base
- [x] V2 — Zoom, Pan, drag & drop des nœuds
- [x] V3 — Data Inspector + colonnes lazy
- [x] V4 — N+1 Detective + Export PNG/SVG
- [ ] V5 — Export SQL/Mermaid ERD
- [ ] V5 — Mode "diff" pour comparer deux snapshots de schéma

## Licence

Distribué sous licence MIT. Voir le fichier [LICENSE](LICENSE) pour plus d'informations.

<p align="right">(<a href="#readme-top">retour en haut</a>)</p>