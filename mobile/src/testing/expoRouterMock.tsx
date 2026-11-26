import { Children, cloneElement, isValidElement, type ReactElement, type ReactNode } from 'react';
import { Text } from 'react-native';

interface LinkProps {
  href: unknown;
  asChild?: boolean;
  children?: ReactNode;
}

export function Link({ href, asChild, children, ...rest }: LinkProps) {
  const child = asChild ? Children.only(children) : null;

  if (isValidElement(child)) {
    return cloneElement(child as ReactElement<{ href?: unknown }>, { href });
  }

  return (
    <Text {...rest} {...{ href }}>
      {children}
    </Text>
  );
}
