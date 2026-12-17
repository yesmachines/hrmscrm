import { Input } from '@/components/ui/input';

export type DateRange = {
    date_from?: string;
    date_to?: string;
};

export default function DateRangeFilters({
    value,
    onChange,
}: {
    value: DateRange;
    onChange: (value: DateRange) => void;
}) {
    return (
        <div className="flex flex-wrap gap-2">
            <label className="flex items-center gap-2 text-sm text-muted-foreground">
                From
                <Input
                    type="date"
                    value={value.date_from ?? ''}
                    max={value.date_to || undefined}
                    onChange={(event) =>
                        onChange({ ...value, date_from: event.target.value })
                    }
                />
            </label>
            <label className="flex items-center gap-2 text-sm text-muted-foreground">
                To
                <Input
                    type="date"
                    value={value.date_to ?? ''}
                    min={value.date_from || undefined}
                    onChange={(event) =>
                        onChange({ ...value, date_to: event.target.value })
                    }
                />
            </label>
        </div>
    );
}
