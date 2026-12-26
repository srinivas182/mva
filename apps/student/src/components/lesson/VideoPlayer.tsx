import { WebView } from 'react-native-webview';

/** Sprint 24E: Android and iOS: the host's player (adaptive, low rungs on weak signal) inside a WebView. */
export function VideoPlayer({ url }: { url: string }) {
  return (
    <WebView
      source={{ uri: url }}
      style={{ flex: 1, backgroundColor: '#000' }}
      allowsFullscreenVideo
      mediaPlaybackRequiresUserAction={false}
      allowsInlineMediaPlayback
      originWhitelist={['https://*']}
    />
  );
}
