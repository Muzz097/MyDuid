import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useState,
  type ReactNode,
} from 'react'
import type {
  SmartInputDraft,
  SmartInputMode,
  SmartInputStage,
  SmartInputState,
} from '@/features/smart-input/types'

type SmartInputContextValue = {
  state: SmartInputState
  openSmartInput: (mode?: SmartInputMode) => void
  closeSmartInput: () => void
  setMode: (mode: SmartInputMode) => void
  setStage: (stage: SmartInputStage) => void
  setDraft: (draft: SmartInputDraft | null) => void
  setErrorMessage: (message: string | null) => void
  resetSmartInput: () => void
}

const initialState: SmartInputState = {
  open: false,
  mode: 'receipt',
  stage: 'idle',
  draft: null,
  errorMessage: null,
}

const SmartInputContext = createContext<SmartInputContextValue | null>(null)

export function SmartInputProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<SmartInputState>(initialState)

  const openSmartInput = useCallback((mode: SmartInputMode = 'receipt') => {
    setState({
      open: true,
      mode,
      stage: 'idle',
      draft: null,
      errorMessage: null,
    })
  }, [])

  const closeSmartInput = useCallback(() => {
    setState((prev) => ({
      ...prev,
      open: false,
      stage: 'idle',
      errorMessage: null,
    }))
  }, [])

  const setMode = useCallback((mode: SmartInputMode) => {
    setState((prev) => ({
      ...prev,
      mode,
      stage: 'idle',
      errorMessage: null,
    }))
  }, [])

  const setStage = useCallback((stage: SmartInputStage) => {
    setState((prev) => ({
      ...prev,
      stage,
    }))
  }, [])

  const setDraft = useCallback((draft: SmartInputDraft | null) => {
    setState((prev) => ({
      ...prev,
      draft,
    }))
  }, [])

  const setErrorMessage = useCallback((errorMessage: string | null) => {
    setState((prev) => ({
      ...prev,
      errorMessage,
    }))
  }, [])

  const resetSmartInput = useCallback(() => {
    setState((prev) => ({
      ...initialState,
      open: prev.open,
      mode: prev.mode,
    }))
  }, [])

  const value = useMemo<SmartInputContextValue>(
    () => ({
      state,
      openSmartInput,
      closeSmartInput,
      setMode,
      setStage,
      setDraft,
      setErrorMessage,
      resetSmartInput,
    }),
    [
      state,
      openSmartInput,
      closeSmartInput,
      setMode,
      setStage,
      setDraft,
      setErrorMessage,
      resetSmartInput,
    ],
  )

  return (
    <SmartInputContext.Provider value={value}>
      {children}
    </SmartInputContext.Provider>
  )
}

export function useSmartInput(): SmartInputContextValue {
  const ctx = useContext(SmartInputContext)
  if (!ctx) {
    throw new Error('useSmartInput harus digunakan di dalam SmartInputProvider')
  }
  return ctx
}
