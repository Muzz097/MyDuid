import type { Components } from 'react-markdown'
import ReactMarkdown from 'react-markdown'
import { cn } from '@/lib/cn'

type AssistantMarkdownProps = {
  content: string
  className?: string
}

/**
 * Merender Markdown pesan asisten tanpa HTML mentah.
 * react-markdown default tidak mengeksekusi HTML/script dari konten AI.
 */
function isSafeUrl(href: string | undefined): href is string {
  if (!href) return false

  try {
    const url = new URL(href, 'https://myd.uid')
    return (
      url.protocol === 'http:' ||
      url.protocol === 'https:' ||
      url.protocol === 'mailto:'
    )
  } catch {
    return false
  }
}

const components: Components = {
  p: ({ children }) => (
    <p className="my-2 break-words first:mt-0 last:mb-0">{children}</p>
  ),
  strong: ({ children }) => (
    <strong className="font-semibold text-ink">{children}</strong>
  ),
  em: ({ children }) => <em className="italic">{children}</em>,
  h1: ({ children }) => (
    <h1 className="mt-3 mb-1.5 text-base font-semibold text-ink first:mt-0">
      {children}
    </h1>
  ),
  h2: ({ children }) => (
    <h2 className="mt-3 mb-1.5 text-[15px] font-semibold text-ink first:mt-0">
      {children}
    </h2>
  ),
  h3: ({ children }) => (
    <h3 className="mt-2.5 mb-1 text-sm font-semibold text-ink first:mt-0">
      {children}
    </h3>
  ),
  h4: ({ children }) => (
    <h4 className="mt-2 mb-1 text-sm font-semibold text-ink first:mt-0">
      {children}
    </h4>
  ),
  h5: ({ children }) => (
    <h5 className="mt-2 mb-1 text-sm font-medium text-ink first:mt-0">
      {children}
    </h5>
  ),
  h6: ({ children }) => (
    <h6 className="mt-2 mb-1 text-xs font-medium uppercase tracking-wide text-ink-soft first:mt-0">
      {children}
    </h6>
  ),
  ul: ({ children }) => (
    <ul className="my-2 list-disc space-y-1 pl-5 marker:text-ink-soft">
      {children}
    </ul>
  ),
  ol: ({ children }) => (
    <ol className="my-2 list-decimal space-y-1 pl-5 marker:text-ink-soft">
      {children}
    </ol>
  ),
  li: ({ children }) => (
    <li className="break-words pl-0.5 leading-relaxed">{children}</li>
  ),
  blockquote: ({ children }) => (
    <blockquote className="my-2 border-l-2 border-brand-300 pl-3 text-ink-soft dark:border-brand-600">
      {children}
    </blockquote>
  ),
  code: ({ className, children }) => {
    const isBlock = Boolean(className?.includes('language-'))
    if (isBlock) {
      return (
        <code className="block whitespace-pre-wrap break-words font-mono text-[12px] text-ink">
          {children}
        </code>
      )
    }

    return (
      <code className="rounded-[var(--radius-control)] bg-muted px-1 py-0.5 font-mono text-[12px] text-ink">
        {children}
      </code>
    )
  },
  pre: ({ children }) => (
    <pre className="my-2 overflow-x-auto rounded-[var(--radius-control)] border border-line bg-muted/80 p-2.5 text-[12px] leading-relaxed">
      {children}
    </pre>
  ),
  a: ({ href, children }) => {
    if (!isSafeUrl(href)) {
      return <span className="break-words">{children}</span>
    }

    return (
      <a
        href={href}
        target="_blank"
        rel="noopener noreferrer nofollow"
        className="break-words font-medium text-brand-700 underline underline-offset-2 transition hover:text-brand-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 dark:text-brand-300 dark:hover:text-brand-200"
      >
        {children}
      </a>
    )
  },
  hr: () => <hr className="my-3 border-line" />,
  br: () => <br />,
}

export function AssistantMarkdown({ content, className }: AssistantMarkdownProps) {
  return (
    <div
      className={cn(
        'break-words text-sm leading-relaxed text-ink [overflow-wrap:anywhere]',
        className,
      )}
    >
      <ReactMarkdown
        // HTML mentah tidak diaktifkan; hanya Markdown aman yang dirender.
        skipHtml
        urlTransform={(url) => (isSafeUrl(url) ? url : '')}
        components={components}
      >
        {content}
      </ReactMarkdown>
    </div>
  )
}
