import { usePreventScreenCapture } from 'expo-screen-capture';

/** Android and iOS: no screenshots or screen recording while a lesson is open. */
export function Protect() {
  usePreventScreenCapture('lesson');
  return null;
}
