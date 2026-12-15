import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Platform } from 'react-native';

/** A photo of a question, shrunk so it uploads quickly on slow rural data (about 150–300 KB). */
export interface QuestionPhoto {
  uri: string;
  width: number;
  height: number;
}

const MAX_SIDE = 1600;

/** Opens the camera or the gallery. Returns null if the student cancels or says no. */
export async function pickQuestionPhoto(
  from: 'camera' | 'library',
  opts: { maxSide?: number; crop?: boolean } = {},
): Promise<QuestionPhoto | null> {
  const maxSide = opts.maxSide ?? MAX_SIDE;
  if (from === 'camera') {
    const p = await ImagePicker.requestCameraPermissionsAsync();
    if (!p.granted) return null;
  }
  const options: ImagePicker.ImagePickerOptions = {
    mediaTypes: ['images'],
    quality: 1,
    allowsEditing: (opts.crop ?? true) && Platform.OS !== 'web',
  };
  const res = from === 'camera' ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
  const asset = res.canceled ? null : res.assets[0];
  if (!asset) return null;
  const scale = Math.min(1, maxSide / Math.max(asset.width || maxSide, asset.height || maxSide));
  const ctx = ImageManipulator.manipulate(asset.uri);
  if (scale < 1) ctx.resize({ width: Math.round(asset.width * scale) });
  const image = await ctx.renderAsync();
  const out = await image.saveAsync({ compress: 0.7, format: SaveFormat.JPEG });
  return { uri: out.uri, width: out.width, height: out.height };
}

/** Adds the photo to a form the way each platform expects. */
export async function appendPhoto(form: FormData, photo: QuestionPhoto, name = 'question.jpg'): Promise<void> {
  if (Platform.OS === 'web') {
    const blob = await (await fetch(photo.uri)).blob();
    form.append('photo', blob, name);
    return;
  }
  form.append('photo', { uri: photo.uri, name, type: 'image/jpeg' } as unknown as Blob);
}
