import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import './index.css'
import './grille/agGrid'
import App from './App'
import { AuthProvider } from './auth/AuthContext'

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      // Rafraîchissement automatique toutes les 60 s et au retour sur
      // l'onglet : suffisant, pas de websocket (§2).
      refetchInterval: 60_000,
      refetchOnWindowFocus: true,
      retry: 1,
      staleTime: 30_000,
    },
  },
})

const racine = document.getElementById('root')

if (!racine) {
  throw new Error("L'élément #root est absent de index.html.")
}

createRoot(racine).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <App />
      </AuthProvider>
    </QueryClientProvider>
  </StrictMode>,
)
