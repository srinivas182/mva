// Sprint 24H: the bundled Kannada web font (woff2) is an asset like images.
const { getDefaultConfig } = require('expo/metro-config');

const config = getDefaultConfig(__dirname);
config.resolver.assetExts.push('woff2');

module.exports = config;
