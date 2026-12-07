import http from 'node:http'
import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

/**
 * Le serveur de développement de PHP (`php -S`) est **mono-thread** : il traite
 * une connexion à la fois et n'a pas de workers sous Windows.
 *
 * Par défaut, le proxy de Vite garde les connexions ouvertes (keep-alive) et
 * en ouvre plusieurs de front — l'application demande activités, projets et
 * agents en parallèle au chargement. Résultat : le serveur PHP est monopolisé
 * par une connexion inactive, les suivantes sont refusées, et le proxy renvoie
 * des 502 qui ressemblent à tort à un problème d'identifiants.
 *
 * Cet agent ferme chaque connexion et n'en ouvre qu'une à la fois : les
 * requêtes sont sérialisées, ce qui correspond à ce que le serveur sait faire.
 * Sans incidence en production, où l'API tourne derrière Apache ou nginx.
 */
const agentSansKeepAlive = new http.Agent({
  keepAlive: false,
  maxSockets: 1,
})

// Le port de l'API se déplace quand 8000 est déjà pris sur la machine
// (Docker Desktop, par exemple). `lancer.sh` renseigne cette variable.
const PORT_API = Number(process.env.API_PORT ?? 8000)

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    port: 5173,
    // Échouer franchement si le port est pris, plutôt que glisser sur 5174 :
    // sinon le script de lancement valide un serveur resté d'une session
    // précédente et on croit tourner sur du code à jour.
    strictPort: true,
    proxy: {
      // Le front et l'API restent en même origine : le cookie de session
      // fonctionne sans CORS ni réglage SameSite particulier (§3).
      '/api': {
        target: `http://127.0.0.1:${PORT_API}`,
        changeOrigin: false,
        agent: agentSansKeepAlive,
      },
    },
  },
  test: {
    // Les pools « threads » et « forks » de Vitest 5.1.2 échouent sur ce
    // poste (Windows, Node 22) : le worker démarre mais le contexte du
    // runner n'est jamais posé, et le premier `describe` lève
    // « Cannot read properties of undefined (reading 'config') ».
    // `vmThreads` fonctionne et suffit ici : les tests sont de la logique
    // pure et de la génération de classeur, sans dépendance aux particularités
    // des workers.
    pool: 'vmThreads',
    // La première génération de classeur charge ExcelJS : le délai par défaut
    // de 5 s est trop court sur un démarrage à froid.
    testTimeout: 30_000,
  },
})
