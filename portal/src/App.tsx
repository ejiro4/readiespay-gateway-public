import { lazy, Suspense } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import SignupPage from './pages/SignupPage'
import KeysPage from './pages/KeysPage'
import LoginPage from './pages/LoginPage'
import ForgotPasswordPage from './pages/ForgotPasswordPage'
import ResetPasswordPage from './pages/ResetPasswordPage'
import DashboardPage from './pages/DashboardPage'
import TransactionsListPage from './pages/TransactionsListPage'
import TransactionDetailPage from './pages/TransactionDetailPage'
import TeamPage from './pages/TeamPage'
import ApiKeysPage from './pages/ApiKeysPage'
import WebhooksPage from './pages/WebhooksPage'
import SettlementsPage from './pages/SettlementsPage'
import SettingsPage from './pages/SettingsPage'
import OnboardingTypePage from './pages/OnboardingTypePage'
import OnboardingProfilePage from './pages/OnboardingProfilePage'
import OnboardingKycPage from './pages/OnboardingKycPage'
import OnboardingKycLtdPage from './pages/OnboardingKycLtdPage'
import AdminLoginPage from './pages/admin/AdminLoginPage'
import AdminQueuePage from './pages/admin/AdminQueuePage'
import AdminSubmissionDetailPage from './pages/admin/AdminSubmissionDetailPage'

const AdminDocsPage = lazy(() => import('./pages/admin/AdminDocsPage'))
import ProtectedRoute from './components/ProtectedRoute'
import AdminProtectedRoute from './components/AdminProtectedRoute'
import { AuthProvider, useAuth } from './context/AuthContext'
import { AdminAuthProvider } from './context/AdminAuthContext'

const queryClient = new QueryClient()

function RootRedirect() {
  const { isAuthenticated } = useAuth()
  return <Navigate to={isAuthenticated ? '/dashboard' : '/login'} replace />
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <AuthProvider>
        <AdminAuthProvider>
          <Routes>
            <Route path="/" element={<RootRedirect />} />
            <Route path="/signup" element={<SignupPage />} />
            <Route path="/login" element={<LoginPage />} />
            <Route path="/forgot-password" element={<ForgotPasswordPage />} />
            <Route path="/reset-password" element={<ResetPasswordPage />} />
            <Route path="/keys" element={<KeysPage />} />
            <Route
              path="/dashboard"
              element={
                <ProtectedRoute>
                  <DashboardPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/transactions"
              element={
                <ProtectedRoute>
                  <TransactionsListPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/transactions/:reference"
              element={
                <ProtectedRoute>
                  <TransactionDetailPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/team"
              element={
                <ProtectedRoute>
                  <TeamPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/api-keys"
              element={
                <ProtectedRoute>
                  <ApiKeysPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/webhooks"
              element={
                <ProtectedRoute>
                  <WebhooksPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/settlements"
              element={
                <ProtectedRoute>
                  <SettlementsPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/settings"
              element={
                <ProtectedRoute>
                  <SettingsPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/onboarding/type"
              element={
                <ProtectedRoute>
                  <OnboardingTypePage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/onboarding/profile"
              element={
                <ProtectedRoute>
                  <OnboardingProfilePage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/onboarding/kyc"
              element={
                <ProtectedRoute>
                  <OnboardingKycPage />
                </ProtectedRoute>
              }
            />
            <Route
              path="/onboarding/kyc-ltd"
              element={
                <ProtectedRoute>
                  <OnboardingKycLtdPage />
                </ProtectedRoute>
              }
            />

            <Route path="/admin/login" element={<AdminLoginPage />} />
            <Route
              path="/admin/queue"
              element={
                <AdminProtectedRoute>
                  <AdminQueuePage />
                </AdminProtectedRoute>
              }
            />
            <Route
              path="/admin/queue/:id"
              element={
                <AdminProtectedRoute>
                  <AdminSubmissionDetailPage />
                </AdminProtectedRoute>
              }
            />
            <Route
              path="/admin/docs"
              element={
                <AdminProtectedRoute>
                  <Suspense fallback={<div className="p-6 text-sm text-ink-600">Loading API reference…</div>}>
                    <AdminDocsPage />
                  </Suspense>
                </AdminProtectedRoute>
              }
            />
            <Route path="/admin" element={<Navigate to="/admin/queue" replace />} />

            <Route path="*" element={<RootRedirect />} />
          </Routes>
        </AdminAuthProvider>
        </AuthProvider>
      </BrowserRouter>
    </QueryClientProvider>
  )
}
