/** Time-of-day greeting for the home screen ("Good evening, Priya"). */
export function greetingFor(date: Date, name?: string): string {
  const hour = date.getHours();
  const part = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
  return name ? `${part}, ${name}` : part;
}
