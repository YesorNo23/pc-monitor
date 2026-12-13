import { useEffect, type ComponentProps } from 'react';
import { Link as RouterLink } from 'react-router-dom';

export function Head({ title }: { title?: string }) {
  useEffect(() => { if (title) document.title = `${title} · PC Monitor`; }, [title]);
  return null;
}

type LinkProps = Omit<ComponentProps<typeof RouterLink>, 'to'> & { href: string; prefetch?: boolean };
export function Link({ href, prefetch: _prefetch, ...props }: LinkProps) {
  return <RouterLink to={href} {...props}/>;
}
