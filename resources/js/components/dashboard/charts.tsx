import { cn } from '@/lib/utils';

export type ChartDatum = {
    label: string;
    value: number;
};

export const chartPalette = [
    '#44a1ec',
    '#06b6d4',
    '#10b981',
    '#f59e0b',
    '#ec4899',
    '#8b5cf6',
] as const;

type DonutChartProps = {
    data: ChartDatum[];
    colors: string[];
    centerLabel: string;
};

export function DonutChart({ data, colors, centerLabel }: DonutChartProps) {
    const total = data.reduce((sum, item) => sum + item.value, 0);
    const radius = 42;
    const circumference = 2 * Math.PI * radius;

    const segments = data.reduce<
        { item: ChartDatum; index: number; length: number; offset: number }[]
    >((accumulator, item, index) => {
        const length = total > 0 ? (item.value / total) * circumference : 0;
        const offset = accumulator.reduce(
            (sum, segment) => sum + segment.length,
            0,
        );

        accumulator.push({ item, index, length, offset });

        return accumulator;
    }, []);

    return (
        <div className="flex flex-col items-center gap-5 sm:flex-row sm:justify-center">
            <div className="relative size-40 shrink-0">
                <svg viewBox="0 0 100 100" className="size-full -rotate-90">
                    <circle
                        cx="50"
                        cy="50"
                        r={radius}
                        fill="none"
                        strokeWidth="12"
                        className="stroke-muted"
                    />
                    {segments
                        .filter((segment) => segment.length > 0)
                        .map((segment) => (
                            <circle
                                key={segment.item.label}
                                cx="50"
                                cy="50"
                                r={radius}
                                fill="none"
                                strokeWidth="12"
                                stroke={colors[segment.index % colors.length]}
                                strokeDasharray={`${segment.length} ${circumference - segment.length}`}
                                strokeDashoffset={-segment.offset}
                            />
                        ))}
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center">
                    <span className="text-3xl font-bold tracking-tight text-foreground">
                        {total}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {centerLabel}
                    </span>
                </div>
            </div>

            <ul className="grid w-full max-w-[200px] gap-2.5">
                {data.map((item, index) => (
                    <li
                        key={item.label}
                        className="flex items-center justify-between gap-3 text-sm"
                    >
                        <span className="flex items-center gap-2 text-muted-foreground">
                            <span
                                className="size-2.5 rounded-full"
                                style={{
                                    backgroundColor:
                                        colors[index % colors.length],
                                }}
                            />
                            {item.label}
                        </span>
                        <span className="font-semibold text-foreground">
                            {item.value}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

type BarListProps = {
    data: ChartDatum[];
};

export function BarList({ data }: BarListProps) {
    const max = Math.max(...data.map((item) => item.value), 1);

    return (
        <ul className="grid gap-4">
            {data.map((item, index) => (
                <li key={item.label} className="grid gap-1.5">
                    <div className="flex items-center justify-between gap-3 text-sm">
                        <span className="truncate font-medium text-foreground">
                            {item.label}
                        </span>
                        <span className="shrink-0 font-semibold text-foreground">
                            {item.value}
                        </span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full transition-all duration-500"
                            style={{
                                width: `${(item.value / max) * 100}%`,
                                backgroundColor:
                                    chartPalette[index % chartPalette.length],
                            }}
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}

type ColumnChartProps = {
    data: ChartDatum[];
    highlightIndex?: number;
};

export function ColumnChart({ data, highlightIndex }: ColumnChartProps) {
    const max = Math.max(...data.map((item) => item.value), 1);

    return (
        <div className="flex h-52 items-end gap-2 sm:gap-3">
            {data.map((item, index) => (
                <div
                    key={item.label}
                    className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2"
                >
                    <span
                        className={cn(
                            'text-xs font-semibold',
                            item.value > 0
                                ? 'text-foreground'
                                : 'text-transparent',
                        )}
                    >
                        {item.value}
                    </span>
                    <div className="flex w-full flex-1 items-end">
                        <div
                            className={cn(
                                'w-full rounded-t-md transition-all duration-500',
                                index === highlightIndex
                                    ? 'bg-primary'
                                    : 'bg-primary/40',
                                item.value === 0 && 'bg-muted',
                            )}
                            style={{
                                height: `${Math.max((item.value / max) * 100, item.value > 0 ? 6 : 3)}%`,
                            }}
                        />
                    </div>
                    <span className="text-xs text-muted-foreground">
                        {item.label}
                    </span>
                </div>
            ))}
        </div>
    );
}
