import { SVGAttributes } from 'react';

/** The VMS mark: a ballot being dropped into a ballot box. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="VMS">
            <rect width="48" height="48" rx="12" fill="#f26a0f" />
            <rect x="16.5" y="8" width="15" height="21" rx="2.5" fill="#fff" />
            <path d="M20 17.5l3 3 5.5-6" fill="none" stroke="#f26a0f" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" />
            <path d="M9 27.5h30v8.5a3.5 3.5 0 0 1-3.5 3.5h-23A3.5 3.5 0 0 1 9 36z" fill="#fff" />
            <rect x="17.5" y="27.5" width="13" height="3.2" rx="1.6" fill="#a84705" />
        </svg>
    );
}
