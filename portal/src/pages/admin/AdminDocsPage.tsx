import { useQuery } from '@tanstack/react-query'
import { ApiReferenceReact } from '@scalar/api-reference-react'
import '@scalar/api-reference-react/style.css'
import AdminLayout from '../../components/AdminLayout'
import { adminApi } from '../../api/admin'

export default function AdminDocsPage() {
  const { data, isLoading, error } = useQuery({
    queryKey: ['admin', 'openapi'],
    queryFn: () => adminApi.openapi(),
    staleTime: 5 * 60 * 1000,
  })

  return (
    <AdminLayout>
      <div className="max-w-none">
        {isLoading && (
          <div className="p-6 text-sm text-ink-600">Loading API reference…</div>
        )}
        {error && (
          <div className="p-6 text-sm text-red-700">
            Could not load the spec. Check that your session is still valid.
          </div>
        )}
        {data && (
          <ApiReferenceReact
            configuration={{
              content: data,
              theme: 'default',
              layout: 'modern',
              hideDownloadButton: false,
            }}
          />
        )}
      </div>
    </AdminLayout>
  )
}
