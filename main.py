from urllib.parse import urlencode
import asyncio
import html
import os
from dotenv import load_dotenv
from aiogram import Bot, Dispatcher, F, types
from aiogram.filters import CommandStart
from aiogram.types import ReplyKeyboardMarkup, KeyboardButton, WebAppInfo

from statist_db import init_db, get_user_rank, get_user_by_place, generate_fun_facts

load_dotenv()
bot = Bot(token=os.getenv("BOT_TOKEN"))
dp = Dispatcher()

MINI_APP_URL = os.getenv("MINI_APP_URL", "https://example.com")

@dp.message(CommandStart())
async def cmd_start(message: types.Message):
    user = message.from_user
    photo_url = ""
    try:
        photos = await bot.get_user_profile_photos(user.id, limit=1)
        if photos.total_count > 0:
            file = await bot.get_file(photos.photos[0][-1].file_id)
            photo_url = f"https://telegram.org{bot.token}/{file.file_path}"
    except Exception:
        pass

    params = urlencode({
        "user_id": user.id,
        "name": user.full_name,
        "username": user.username or "",
        "photo": photo_url
    })
    app_url = f"{MINI_APP_URL}?{params}"

    main_kb = ReplyKeyboardMarkup(
        keyboard=[
            [KeyboardButton(text="🚀 Открыть приложение", web_app=WebAppInfo(url=app_url))]
        ],
        resize_keyboard=True
    )
    await message.answer(
        f"Привет, {user.first_name}! ✨\nНажми на кнопку ниже, чтобы открыть приложение:",
        reply_markup=main_kb
    )

@dp.message(F.text == "📊 Моя статистика")
async def my_stats(message: types.Message):
    user, rank, total = await get_user_rank(message.from_user.id)
    if not user:
        await message.answer("Твоей статистики пока нет. Сначала посмотри свою статистику!")
        return

    facts = await generate_fun_facts(
        user.total_messages, user.voice_and_circles,
        user.stars_bought, user.stars_spent,
        user.app_visits, user.hours_spent
    )
    text = (
        f"🏆 <b>Твоё место в рейтинге:</b> #{rank} из {total}\n"
        f"🪙 <b>Валюта:</b> {user.coins} монет\n\n"
        f"💬 <b>Сообщений:</b> {user.total_messages}\n<i>{facts['messages_fact']}</i>\n\n"
        f"🎙 <b>Голосовых и кружков:</b> {user.voice_and_circles}\n<i>{facts['voice_fact']}</i>\n\n"
        f"⏳ <b>Часов онлайн:</b> {user.hours_spent}\n<i>{facts['hours_fact']}</i>"
    )
    await message.answer(text, parse_mode="HTML")

@dp.message(F.text == "🔍 Поиск по месту")
async def ask_place(message: types.Message):
    await message.answer("Напиши номер места цифрой (например: <code>1</code> или <code>154</code>):", parse_mode="HTML")

@dp.message(F.text.isdigit())
async def search_place(message: types.Message):
    place = int(message.text)
    found = await get_user_by_place(place)
    if not found:
        await message.answer(f"🔍 По месту <b>#{place}</b> ничего не найдено.", parse_mode="HTML")
        return

    name = html.escape(found.username or f"User {found.user_id}")
    await message.answer(
        f"🏅 <b>Место #{place}:</b> {name}\n"
        f"🪙 Монет: <b>{found.coins}</b> | 💬 Сообщений: <b>{found.total_messages}</b>",
        parse_mode="HTML"
    )

async def main():
    await init_db()
    print("Бот Итогов Telegram запущен!")
    await dp.start_polling(bot)

import io
import json
from collections import Counter
from aiogram import F
from statist_db import save_user_stats

@dp.message(F.document)
async def handle_export_json(message: types.Message):
    doc = message.document
    if not doc.file_name or not doc.file_name.endswith(".json"):
        await message.answer("Отправь файл экспорта истории в формате <b>result.json</b> из Telegram Desktop!")
        return

    wait_msg = await message.answer("⏳ Читаю твой архив сообщений... Это займёт пару секунд.")
    try:
        file_info = await bot.get_file(doc.file_id)
        buf = io.BytesIO()
        await bot.download_file(file_info.file_path, buf)
        data = json.loads(buf.getvalue().decode("utf-8"))

        user_id = message.from_user.id
        my_from_id = f"user{user_id}"

        total_msgs = 0
        voice_circles = 0
        chat_counter = Counter()

        # Проходим по всем чатам из экспорта Telegram Desktop
        chats = data.get("chats", {}).get("list", [])
        for chat in chats:
            chat_name = chat.get("name") or "Личный чат"
            for msg in chat.get("messages", []):
                if msg.get("type") == "message" and msg.get("from_id") == my_from_id:
                    total_msgs += 1
                    chat_counter[chat_name] += 1
                    if msg.get("media_type") in ("voice_message", "video_message"):
                        voice_circles += 1

        top_3 = [{"name": name, "count": cnt} for name, cnt in chat_counter.most_common(3)]
        hours_spent = max(1, total_msgs // 50)

        await save_user_stats(
            user_id=user_id,
            username=message.from_user.username or message.from_user.full_name,
            total_messages=total_msgs,
            voice_and_circles=voice_circles,
            stars_bought=0,
            stars_spent=0,
            app_visits=1,
            hours_spent=hours_spent,
            top_chats=json.dumps(top_3, ensure_ascii=False)
        )

        await wait_msg.edit_text(
            f"✅ <b>Готово! Настоящие итоги загружены:</b>\n\n"
            f"💬 Сообщений: <b>{total_msgs:,}</b>\n"
            f"🎙 Голосовых и кружков: <b>{voice_circles}</b>\n\n"
            f"Открывай приложение — все цифры и твоё место в рейтинге обновились!"
        )
    except Exception as e:
        await wait_msg.edit_text(f"❌ Не удалось прочитать файл. Убедись, что это <b>result.json</b> из Telegram Desktop.\nОшибка: {e}")

if __name__ == "__main__":
    asyncio.run(main())