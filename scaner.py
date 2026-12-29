import asyncio
import json
import os
from dotenv import load_dotenv
from telethon import TelegramClient
from statist_db import init_db, save_user_stats

load_dotenv()
API_ID = int(os.getenv("API_ID"))
API_HASH = os.getenv("API_HASH")

client = TelegramClient("my_account_session", API_ID, API_HASH)

async def scan_account():
    await init_db()
    await client.start()
    me = await client.get_me()
    print(f"Чекаем аккаунт: {me.first_name} (@{me.username})...")

    total_messages = 0
    voice_and_circles = 0
    chat_counts = []

    # Проходим по 30 самым активным диалогам (чтобы не словить лимит Telegram FloodWait)
    async for dialog in client.iter_dialogs(limit=30):
        if dialog.is_channel and not dialog.is_group:
            continue

        msg_in_chat = 0
        async for msg in client.iter_messages(dialog.id, from_user="me", limit=2000):
            msg_in_chat += 1
            total_messages += 1
            if msg.voice or msg.video_note:
                voice_and_circles += 1

        if msg_in_chat > 0:
            chat_counts.append({"name": dialog.name, "count": msg_in_chat})
        await asyncio.sleep(0.5)  # Небольшая пауза для безопасности аккаунта

    # Сортируем чаты по активности и берём Топ-5
    chat_counts.sort(key=lambda x: x["count"], reverse=True)
    top_chats_json = json.dumps(chat_counts[:5], ensure_ascii=False)

    # Примерная оценка часов онлайн (1 сообщение ~ 30 сек активности)
    hours_spent = max(1, round((total_messages * 0.5) / 60))

    await save_user_stats(
        user_id=me.id,
        username=me.username or me.first_name,
        total_messages=total_messages,
        voice_and_circles=voice_and_circles,
        stars_bought=0,   # Звёзды и визиты можно передавать или обновлять через бота
        stars_spent=0,
        app_visits=1,
        hours_spent=hours_spent,
        top_chats=top_chats_json
    )
    print(f"Готово! Найдено {total_messages} сообщений, {voice_and_circles} голосовых/кружков. Сохранено в PostgreSQL!")

if __name__ == "__main__":
    with client:
        client.loop.run_until_complete(scan_account())
