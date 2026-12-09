interface PersonFigureProps {
    sex: 'M' | 'F' | null;
    age: number | null;
    className?: string;
}

/** A flat picture of a person: male or female, with gray hair from age 60. */
export default function PersonFigure({ sex, age, className }: PersonFigureProps) {
    const hair = age !== null && age >= 60 ? '#b4bac3' : '#33292a';
    const skin = '#f1c5a0';

    if (sex === 'F') {
        return (
            <svg viewBox="0 0 64 64" aria-hidden="true" className={className}>
                <rect width="64" height="64" fill="#fde7ef" />
                <path
                    d="M17 46C14 38 18 34 18 27C18 17 24 10.5 32 10.5S46 17 46 27C46 34 50 38 47 46C43 49 39 48 37 46H27C25 48 21 49 17 46Z"
                    fill={hair}
                />
                <path d="M11 64C13 51 21 45 32 45S51 51 53 64Z" fill="#e0628c" />
                <rect x="28" y="35" width="8" height="12" rx="3" fill={skin} />
                <path d="M26.5 45.5Q32 54 37.5 45.5Z" fill={skin} />
                <ellipse cx="32" cy="27.5" rx="10.5" ry="12" fill={skin} />
                <path d="M20.8 27C20.5 18 25.5 13.5 32 13.5S43.5 18 43.2 27C37.5 26 32.5 23.5 30 19.5C28 23 24.8 25.8 20.8 27Z" fill={hair} />
            </svg>
        );
    }

    return (
        <svg viewBox="0 0 64 64" aria-hidden="true" className={className}>
            <rect width="64" height="64" fill="#e4effb" />
            <path d="M11 64C12 51 21 45 32 45S52 51 53 64Z" fill="#3b7fc4" />
            <rect x="27.5" y="35" width="9" height="12" rx="3" fill={skin} />
            <path d="M26 45.5L32 53L38 45.5L35 44H29Z" fill="#fff" />
            <ellipse cx="32" cy="27.5" rx="11" ry="12.5" fill={skin} />
            <path
                d="M20.5 28C19 17 24.5 11.5 33 11.5C41.5 11.5 45.5 17.5 43.5 28C42 26.5 41.3 23.5 40.8 21C36 23.8 28.5 24.5 23 22.8C22.6 24.8 21.8 27 20.5 28Z"
                fill={hair}
            />
        </svg>
    );
}
