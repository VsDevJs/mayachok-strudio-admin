import siteData from "./site.json";
import priceData from "./price.json";

export const site = siteData;

export type PriceGroup = {
  title?: string;
  schedule: string[];
  prices: { label: string; value: string; oldValue?: string }[];
  duration?: string;
};

export type PriceItem = {
  id: string;
  icon: "heart" | "sprout" | "music" | "puzzle" | "party";
  title: string;
  description: string;
  groups: PriceGroup[];
};

export const price = priceData as { title: string; lead: string; items: PriceItem[] };
