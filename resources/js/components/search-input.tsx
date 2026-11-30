import { Search } from 'lucide-react';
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
    inputClassName = 'bg-white pl-9',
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
            <Search className="absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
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
        </form>
    );
}
