import { colors, radius } from '@mva/shared';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';
import { fonts } from '@/lib/theme';

/**
 * Sprint 24A: English / ಕನ್ನಡ. Each name is written in its own script, so a student who cannot read
 * the other language still finds theirs.
 */
export function LanguageSwitch({ dark = false }: { dark?: boolean }) {
  const { api, lang, changeLanguage } = useSession();
  // Sprint 24D: languages HQ publishes appear next to Kannada and English.
  const [list, setList] = useState<{ code: string; name: string }[]>([
    { code: 'kn', name: t.language.names.kn },
    { code: 'en', name: t.language.names.en },
  ]);
  useEffect(() => {
    api.languages().then(
      (r) => setList((x) => [...x, ...r.languages.filter((l) => !x.some((y) => y.code === l.code))]),
      () => undefined,
    );
  }, [api]);
  return (
    <View accessibilityRole="radiogroup" accessibilityLabel={t.language.pick} style={styles.row}>
      {list.map(({ code, name }) => {
        const on = lang === code;
        return (
          <Pressable
            key={code}
            accessibilityRole="radio"
            accessibilityState={{ checked: on }}
            accessibilityLanguage={code}
            onPress={() => changeLanguage(code)}
            style={[styles.chip, dark ? styles.chipDark : null, on ? styles.on : null]}
          >
            <Text style={[styles.text, dark && !on ? styles.textDark : null, on ? styles.textOn : null]}>{name}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: {
    minHeight: 44,
    paddingHorizontal: 16,
    justifyContent: 'center',
    borderRadius: radius.pill,
    borderWidth: 1.5,
    borderColor: '#D5E3E3',
    backgroundColor: '#fff',
  },
  chipDark: { borderColor: '#23495A', backgroundColor: '#0C2632' },
  on: { backgroundColor: colors.gold, borderColor: colors.gold },
  text: { color: colors.primaryDeep, fontFamily: fonts.strong, fontSize: 15 },
  textDark: { color: '#CFE3E5' },
  textOn: { color: colors.primaryDeep },
});
