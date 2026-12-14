/** Sprint 10B: shared bits for the faculty portal. */
export const STATES = ['not_started', 'learning', 'practising', 'strong', 'mastered', 'needs_refresh'] as const;
export type State = (typeof STATES)[number];
export const stateLabel: Record<State, string> = {
    not_started: 'Not started',
    learning: 'Learning',
    practising: 'Practising',
    strong: 'Strong',
    mastered: 'Mastered',
    needs_refresh: 'Needs a refresh',
};
// Mayura palette: ink to teal to gold; refresh in iris.
export const stateColour: Record<State, string> = {
    not_started: '#D7E0E3',
    learning: '#9FC9CB',
    practising: '#3E9BA0',
    strong: '#0E6B73',
    mastered: '#F2B233',
    needs_refresh: '#7B6CF6',
};

export function Legend() {
    return (
        <div className="flex flex-wrap gap-3 text-xs">
            {STATES.map((s) => (
                <span key={s} className="flex items-center gap-1">
                    <span className="inline-block h-3 w-3 rounded-sm" style={{ background: stateColour[s] }} />
                    {stateLabel[s]}
                </span>
            ))}
        </div>
    );
}
