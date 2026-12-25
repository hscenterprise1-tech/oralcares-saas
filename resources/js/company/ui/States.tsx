import React from 'react';
import { Link } from '@inertiajs/react';
import { AlertOctagon, FileQuestion, Inbox, Lock, SearchX } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button } from './Button';

interface StateProps {
  title: string;
  description?: React.ReactNode;
  /** One next step the viewer is allowed to take. Never an action they would be refused. */
  action?: React.ReactNode;
  className?: string;
  compact?: boolean;
}

function StateBase({ icon: Icon, tone, title, description, action, className, compact }: StateProps & { icon: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>; tone: string }) {
  return (
    <div className={cn('flex flex-col items-center text-center', compact ? 'px-4 py-8' : 'px-6 py-14', className)}>
      <span className={cn('mb-4 flex h-12 w-12 items-center justify-center rounded-full', tone)}>
        <Icon className="h-6 w-6" aria-hidden />
      </span>
      <h2 className="text-co-lg font-semibold text-co-ink">{title}</h2>
      {description && <p className="mt-1.5 max-w-md text-co-sm text-co-text-muted">{description}</p>}
      {action && <div className="mt-5 flex flex-wrap items-center justify-center gap-2">{action}</div>}
    </div>
  );
}

/** Nothing here yet: says what the screen is for and offers the one next step. */
export function EmptyState(props: StateProps) {
  return <StateBase icon={Inbox} tone="bg-co-primary-soft text-co-primary-soft-text" {...props} />;
}

/** A search or filter matched nothing: says so and offers to clear it. */
export function NoResultsState(props: StateProps) {
  return <StateBase icon={SearchX} tone="bg-co-slate-100 text-co-slate-600" {...props} />;
}

/** Something failed to load or save. States the reason and offers a retry. */
export function ErrorState({ title = 'Something went wrong', description = 'The page could not be loaded. Try again; if it keeps happening, tell your administrator.', onRetry, ...rest }: Partial<StateProps> & { onRetry?: () => void }) {
  return (
    <div role="alert">
      <StateBase
        icon={AlertOctagon}
        tone="bg-co-danger-bg text-co-danger-fg"
        title={title}
        description={description}
        action={onRetry ? <Button variant="secondary" onClick={onRetry}>Try again</Button> : undefined}
        {...rest}
      />
    </div>
  );
}

/** The viewer's role does not include this. The server has already refused; this explains it. */
export function PermissionDenied({ title = 'You do not have access to this', description = 'Your role does not include this page. If you need it, ask an administrator to add it to your role.', homeHref = '/company/dashboard' }: { title?: string; description?: string; homeHref?: string }) {
  return (
    <StateBase
      icon={Lock}
      tone="bg-co-warning-bg text-co-warning-fg"
      title={title}
      description={description}
      action={
        <Link href={homeHref} className="inline-flex h-10 items-center rounded-co-md bg-co-primary px-4 text-co-base font-semibold text-co-on-primary hover:bg-co-primary-hover">
          Go to dashboard
        </Link>
      }
    />
  );
}

export function NotFoundState({ title = 'We could not find that', description = 'The page or record may have been moved or removed.', homeHref = '/company/dashboard' }: { title?: string; description?: string; homeHref?: string }) {
  return (
    <StateBase
      icon={FileQuestion}
      tone="bg-co-slate-100 text-co-slate-600"
      title={title}
      description={description}
      action={
        <Link href={homeHref} className="inline-flex h-10 items-center rounded-co-md bg-co-primary px-4 text-co-base font-semibold text-co-on-primary hover:bg-co-primary-hover">
          Go to dashboard
        </Link>
      }
    />
  );
}

/**
 * Stops one screen's crash from taking down the whole portal.
 * Shows the error state with a retry that re-renders the content.
 */
export class ErrorBoundary extends React.Component<{ children: React.ReactNode; onError?: (error: Error) => void }, { error: Error | null }> {
  state = { error: null as Error | null };

  static getDerivedStateFromError(error: Error) {
    return { error };
  }

  componentDidCatch(error: Error) {
    this.props.onError?.(error);
  }

  render() {
    if (this.state.error) {
      return <ErrorState onRetry={() => this.setState({ error: null })} />;
    }

    return this.props.children;
  }
}
