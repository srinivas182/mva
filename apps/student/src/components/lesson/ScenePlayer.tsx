import { type ComponentType, type Ref, useImperativeHandle, useMemo, useRef } from 'react';
import { StyleSheet } from 'react-native';
import { WebView as RNWebView, type WebViewMessageEvent, type WebViewProps } from 'react-native-webview';
import { parseEvent, sceneHtml, type ScenePlayerProps } from './sceneHtml';

// react-native-webview 14 ships class types that React 19's JSX types read as `never`; same component, typed explicitly.
const WebView = RNWebView as unknown as ComponentType<WebViewProps & { ref?: Ref<RNWebView> }>;

/** Android and iOS: the same 3D engine as HQ, inside a WebView. Touch to turn the scene. */
export function ScenePlayer({ onEvent, ref }: ScenePlayerProps) {
  const view = useRef<RNWebView>(null);
  const html = useMemo(() => sceneHtml(), []);
  useImperativeHandle(ref, () => ({
    send: (cmd) => {
      const json = JSON.stringify(JSON.stringify(cmd));
      view.current?.injectJavaScript(`window.dispatchEvent(new MessageEvent('message',{data:${json}}));true;`);
    },
  }));
  return (
    <WebView
      ref={view}
      style={styles.view}
      originWhitelist={['*']}
      source={{ html }}
      onMessage={(e: WebViewMessageEvent) => {
        const ev = parseEvent(e.nativeEvent.data);
        if (ev) onEvent(ev);
      }}
      scrollEnabled={false}
      overScrollMode="never"
      setSupportMultipleWindows={false}
      javaScriptEnabled
      allowsInlineMediaPlayback
    />
  );
}

const styles = StyleSheet.create({ view: { flex: 1, backgroundColor: '#eef3f4' } });
