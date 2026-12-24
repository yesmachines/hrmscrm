import { Search, X } from 'lucide-react';
import { useRef } from 'react';
import { Input } from '@/components/ui/input';

type Props = {
    value: string;
    onChange: (value: string) => void;
    onSearch: (value: string) => void;
    placeholder?: string;
    className?: string;
    inputClassName?: string;
};

export default function SearchInput({
    value,
    onChange,
    onSearch,
    placeholder = 'Search...',
    className = 'relative flex-1 sm:w-64',
    inputClassName = 'bg-background pl-9 pr-8',
}: Props) {
    const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();

                if (timerRef.current) {
                    clearTimeout(timerRef.current);
                }

                onSearch(value);
            }}
            className={className}
        >
            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                type="text"
                placeholder={placeholder}
                className={inputClassName}
                value={value}
                onChange={(e) => {
                    const nextValue = e.target.value;
                    onChange(nextValue);

                    if (timerRef.current) {
                        clearTimeout(timerRef.current);
                    }

                    timerRef.current = setTimeout(() => {
                        onSearch(nextValue);
                    }, 300);
                }}
            />
            {value && (
                <button
                    type="button"
                    aria-label="Clear search"
                    onClick={() => {
                        if (timerRef.current) {
                            clearTimeout(timerRef.current);
                        }
                        onChange('');
                        onSearch('');
                    }}
                    className="absolute top-1/2 right-2.5 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                >
                    <X className="size-4" />
                </button>
            )}
        </form>
    );
}
