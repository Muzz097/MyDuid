const WELCOME_SEEN_KEY = 'myduid.welcome_seen'

/**
 * Checks whether the user has already completed or skipped the Welcome Experience.
 */
export function hasSeenWelcome(): boolean {
  if (typeof window === 'undefined') return true
  try {
    return window.localStorage.getItem(WELCOME_SEEN_KEY) === 'true'
  } catch {
    return false
  }
}

/**
 * Persists that the Welcome Experience has been completed or skipped.
 */
export function markWelcomeSeen(): void {
  if (typeof window === 'undefined') return
  try {
    window.localStorage.setItem(WELCOME_SEEN_KEY, 'true')
  } catch {
    // Ignore storage quota or private browsing errors
  }
}
