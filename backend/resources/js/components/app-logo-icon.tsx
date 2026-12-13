import { SVGAttributes } from 'react';

/** Mayura mark: the eye of a peacock feather — teal vane, gold ring, deep-ink centre. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg viewBox="0 0 32 40" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {...props}>
            <path d="M16 1C7.5 10 3 18.5 3 25.5 3 33.4 8.8 39 16 39s13-5.6 13-13.5C29 18.5 24.5 10 16 1Z" fill="#14838c" />
            <path d="M16 12c-4.6 5-7 9.8-7 13.6 0 4.3 3.1 7.4 7 7.4s7-3.1 7-7.4C23 21.8 20.6 17 16 12Z" fill="#f2b233" />
            <path d="M16 19c-2.3 2.5-3.5 4.8-3.5 6.7 0 2.1 1.6 3.6 3.5 3.6s3.5-1.5 3.5-3.6c0-1.9-1.2-4.2-3.5-6.7Z" fill="#0a2e3f" />
        </svg>
    );
}
