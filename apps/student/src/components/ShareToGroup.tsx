import { type GroupList } from '@mva/shared';
import { useState } from 'react';
import { View } from 'react-native';
import { Button, Lead } from '@/components/ui';
import { t } from '@/i18n/en';
import { useSession } from '@/lib/session';

const T = t.groups;

/** Sprint 10D: share a question or a flashcard with one of the student's study groups. */
export function ShareToGroup({ questionId, itemId, card }: { questionId?: number; itemId?: number; card?: number }) {
  const { api } = useSession();
  const [groups, setGroups] = useState<GroupList['mine'] | null>(null);
  const [done, setDone] = useState(false);

  if (done) return <Lead muted>{T.shared}</Lead>;
  if (!groups) {
    return (
      <Button
        title={T.shareTo}
        kind="link"
        onPress={() =>
          api.groups().then(
            (r) => setGroups(r.mine),
            () => setGroups([]),
          )
        }
      />
    );
  }
  return (
    <View>
      {groups.map((g) => (
        <Button
          key={g.id}
          title={g.name}
          kind="secondary"
          onPress={() =>
            api
              .groupPost(g.id, { kind: 'share', question_id: questionId, content_item_id: itemId, card })
              .then(() => setDone(true))
              .catch(() => setGroups(null))
          }
        />
      ))}
      {!groups.length ? <Lead muted>{T.none}</Lead> : null}
      <Button title={T.cancel} kind="link" onPress={() => setGroups(null)} />
    </View>
  );
}
