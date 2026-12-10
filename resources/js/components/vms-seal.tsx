import { SVGAttributes } from 'react';

const ticks = Array.from({ length: 36 }, (_, i) => i * 10);

/** Round seal of the VMS: a ballot and ballot box inside a ring of tick marks. */
export default function VmsSeal(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="VMS seal">
            <circle cx="24" cy="24" r="23" fill="#fff" stroke="#f26a0f" strokeWidth="1.6" />
            {ticks.map((angle) => (
                <rect key={angle} x="23.4" y="2.2" width="1.2" height="3.4" fill="#1f2733" transform={`rotate(${angle} 24 24)`} />
            ))}
            <circle cx="24" cy="24" r="16.5" fill="#f26a0f" />
            <circle cx="24" cy="24" r="15" fill="none" stroke="#fff" strokeWidth=".8" opacity=".8" />
            <rect x="18.5" y="12" width="11" height="15" rx="1.6" fill="#fff" />
            <path d="M21.2 18.8l2.2 2.2 3.8-4.3" fill="none" stroke="#f26a0f" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
            <path d="M14 27h20v6.5a2 2 0 0 1-2 2H16a2 2 0 0 1-2-2z" fill="#fff" />
            <rect x="19.5" y="27" width="9" height="2.4" rx="1.2" fill="#f26a0f" />
        </svg>
    );
}
