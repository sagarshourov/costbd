import React from 'react'
import {ShieldCheck, FileText, ArrowRight} from 'lucide-react'
import {useLanguage} from './Language'
import './legal.css'

const privacy=[
 ['Information you provide','When you register, we store your name, email and account details. Passwords are stored as hashes. If you sign in with Google, we use your Google account identifier, verified email and name to create or connect your customer account. CostBD does not receive your Google password.',
 'আপনার দেওয়া তথ্য','নিবন্ধনের সময় আমরা আপনার নাম, ইমেইল ও অ্যাকাউন্টের তথ্য রাখি। পাসওয়ার্ড হ্যাশ করে রাখা হয়। Google দিয়ে নিবন্ধন বা অ্যাকাউন্ট সংযোগের জন্য আমরা আপনার Google অ্যাকাউন্টের পরিচিতি, যাচাইকৃত ইমেইল ও নাম ব্যবহার করি। CostBD আপনার Google পাসওয়ার্ড পায় না।'],
 ['Shopping and orders','We use saved products and target prices to show your watchlist and send price alerts. For orders on CostBD, we use the recipient’s name, phone number, address, order details and any payment or return records to process purchases and resolve issues. If you subscribe, we use your email for the newsletter.',
 'কেনাকাটা ও অর্ডার','পছন্দের পণ্য ও নির্ধারিত দাম দিয়ে আমরা আপনার তালিকা ও দামের বিজ্ঞপ্তি দেখাই। CostBD-তে অর্ডার পরিচালনা ও সমস্যা সমাধানের জন্য প্রাপকের নাম, ফোন, ঠিকানা, অর্ডার, পেমেন্ট ও ফেরতের তথ্য ব্যবহার করি। নিউজলেটারে নিবন্ধন করলে ইমেইলে খবর পাঠাই।'],
 ['Cookies and browser storage','Cookies keep you signed in, protect forms and remember your language. Your browser can also store saved products and cart items. Clearing site data can sign you out and remove items stored only on that device.',
 'কুকি ও ব্রাউজারের তথ্য','কুকি লগইন সচল রাখে, ফর্ম সুরক্ষিত করে ও ভাষা মনে রাখে। পছন্দের পণ্য ও কার্টের তথ্য ব্রাউজারেও থাকতে পারে। সাইটের তথ্য মুছলে লগআউট হতে পারেন এবং শুধু ওই ডিভাইসে রাখা পণ্য হারাতে পারেন।'],
 ['Stores and affiliate links','We record which offer was opened, the time and a click identifier. Affiliate links may pass that identifier to a store to attribute a sale. We may earn a commission. Once you visit another website, its privacy policy applies.',
 'দোকান ও অ্যাফিলিয়েট লিংক','কোন অফার কখন খোলা হয়েছে তা একটি ক্লিক আইডিসহ রাখি। বিক্রির উৎস শনাক্ত করতে অ্যাফিলিয়েট লিংক দিয়ে দোকানে সেই আইডি পাঠানো হতে পারে। আমরা কমিশন পেতে পারি। অন্য সাইটে গেলে তাদের গোপনীয়তা নীতি প্রযোজ্য।'],
 ['Who receives information','We share relevant order details with sellers, delivery partners and payment providers to complete orders. Hosting and account services process data to operate CostBD. We may disclose information when legally required or to investigate misuse.',
 'কারা তথ্য পান','অর্ডার সম্পন্ন করতে বিক্রেতা, ডেলিভারি ও পেমেন্ট সেবাদাতাদের প্রয়োজনীয় তথ্য দিই। হোস্টিং ও অ্যাকাউন্ট সেবাদাতারা সাইট পরিচালনার জন্য তথ্য প্রক্রিয়া করেন। আইনি প্রয়োজনে বা অপব্যবহার তদন্তে তথ্য প্রকাশ করতে হতে পারে।'],
 ['Retention and your choices','We keep information as needed to provide the service, resolve disputes and maintain transaction records. Edit your profile, remove saved items or pause alerts in your customer panel. Email us from your registered address to request a copy, correction, deletion or newsletter removal. Some order and accounting records may need to be retained.',
 'তথ্য সংরক্ষণ ও আপনার পছন্দ','সেবা প্রদান, বিরোধ নিষ্পত্তি ও লেনদেনের হিসাবের জন্য প্রয়োজন অনুযায়ী তথ্য রাখি। গ্রাহক প্যানেলে প্রোফাইল পরিবর্তন, পণ্য অপসারণ বা বিজ্ঞপ্তি বন্ধ করতে পারেন। তথ্যের কপি, সংশোধন, মুছে ফেলা বা নিউজলেটার বন্ধের অনুরোধ নিবন্ধিত ইমেইল থেকে পাঠান। কিছু অর্ডার ও হিসাবের তথ্য রাখতে হতে পারে।']
]
const terms=[
 ['Using CostBD','CostBD helps you compare products and prices in Bangladesh. By using the service you agree to these terms. Provide accurate account information, keep login details private and report any unauthorized activity promptly.',
 'CostBD ব্যবহার','CostBD বাংলাদেশে পণ্য ও দাম তুলনা করতে সাহায্য করে। সেবা ব্যবহার করলে আপনি এই শর্তগুলোতে সম্মত হন। সঠিক তথ্য দিন, লগইনের তথ্য গোপন রাখুন এবং অনুমতি ছাড়া অ্যাকাউন্ট ব্যবহার হলে দ্রুত জানান।'],
 ['Prices and availability','Prices are shown in Bangladeshi taka. Stock, discounts and delivery fees can change after an update. An unknown delivery charge does not mean free delivery. Check the exact variant, seller, warranty and final total before paying.',
 'দাম ও প্রাপ্যতা','দাম বাংলাদেশি টাকায় দেখানো হয়। মজুত, ছাড় ও ডেলিভারি খরচ বদলাতে পারে। খরচ জানা না থাকলে ডেলিভারি বিনামূল্যে ধরে নেবেন না। কেনার আগে ভ্যারিয়েন্ট, বিক্রেতা, ওয়ারেন্টি ও মোট দাম যাচাই করুন।'],
 ['Purchases on other websites','When you follow a store link, you buy from that store under its checkout, delivery, warranty and return terms. Contact that seller about an external order. CostBD may receive a commission through affiliate links.',
 'অন্য সাইটে কেনাকাটা','দোকানের লিংকে গেলে সেই বিক্রেতার পেমেন্ট, ডেলিভারি, ওয়ারেন্টি ও ফেরতের শর্তে কিনবেন। ওই অর্ডারের জন্য সরাসরি বিক্রেতার সঙ্গে যোগাযোগ করুন। অ্যাফিলিয়েট লিংক থেকে CostBD কমিশন পেতে পারে।'],
 ['Orders placed on CostBD','Review the seller, quantity, payment method and delivery details before submitting an order. Check Orders in your customer panel for status and available return options. If you need help, send the order number and a description of the problem. Never send passwords or one-time codes.',
 'CostBD-তে অর্ডার','অর্ডার দেওয়ার আগে বিক্রেতা, পরিমাণ, পেমেন্ট পদ্ধতি ও ডেলিভারির তথ্য যাচাই করুন। গ্রাহক প্যানেলের অর্ডার বিভাগে অবস্থা ও ফেরতের সুযোগ দেখুন। সহায়তার জন্য অর্ডার নম্বর ও সমস্যার বিবরণ পাঠান। পাসওয়ার্ড বা একবার ব্যবহারযোগ্য কোড পাঠাবেন না।'],
 ['Fair use and seller listings','Do not submit misleading offers, impersonate others, manipulate comparisons or interfere with the service. Sellers are responsible for accurate listings and fulfilling their commitments. We may restrict accounts or remove listings involved in fraud or misuse.',
 'সঠিক ব্যবহার ও বিক্রেতার দায়িত্ব','ভুল অফার দেওয়া, অন্যের পরিচয় ব্যবহার, তুলনার ফল বদলানো বা সেবায় বাধা দেওয়া যাবে না। সঠিক তথ্য দেওয়া ও প্রতিশ্রুতি রক্ষা বিক্রেতার দায়িত্ব। প্রতারণা বা অপব্যবহারের ক্ষেত্রে আমরা অ্যাকাউন্ট সীমিত বা পণ্যের তালিকা সরাতে পারি।'],
 ['Service updates','Price alerts and availability information can be delayed. We may update the service and these terms. Changes will appear here with a revised date. These terms do not limit consumer rights that apply to your purchase.',
 'সেবার পরিবর্তন','দামের বিজ্ঞপ্তি বা মজুতের তথ্য দেরিতে আসতে পারে। সেবা ও শর্ত পরিবর্তিত হলে সংশোধিত তারিখসহ এখানে জানানো হবে। আপনার কেনাকাটায় প্রযোজ্য ভোক্তা অধিকার এই শর্তে সীমিত হয় না।']
]
export default function Legal({path}){
 const bn=useLanguage().lang==='bn', priv=path==='/privacy-policy', idx=bn?2:0
 const rows=priv?privacy:terms, Icon=priv?ShieldCheck:FileText
 const a=bn?'গোপনীয়তা নীতি':'Privacy Policy', b=bn?'সেবার শর্তাবলি':'Terms of Service'
 return <div className="policy">
 <div className="policy-top"><Icon size={34}/><h1>{priv?a:b}</h1><p>{bn?'সর্বশেষ হালনাগাদ ২৬ ডিসেম্বর ২০২৬':'Last updated 26 December 2026'}</p></div>
 <div className="policy-body"><nav aria-label={bn?'সূচিপত্র':'On this page'}><strong>{bn?'সূচিপত্র':'On this page'}</strong>
 {rows.map((r,i)=><a key={i} href={'#part-'+i}>{r[idx]}</a>)}
 <a href={priv?'/terms-of-service':'/privacy-policy'}>{priv?b:a} <ArrowRight size={16}/></a></nav>
 <div>{rows.map((r,i)=><section id={'part-'+i} key={i}><h2>{r[idx]}</h2><p>{r[idx+1]}</p></section>)}
 <section><h2>{bn?'যোগাযোগ':'Contact CostBD'}</h2><a href="mailto:support@costbd.com">support@costbd.com</a></section></div></div></div>
}
