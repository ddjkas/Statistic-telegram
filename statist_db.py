import os
from dotenv import load_dotenv
from sqlalchemy import BigInteger, String, select, func
from sqlalchemy.orm import DeclarativeBase, Mapped, mapped_column
from sqlalchemy.ext.asyncio import create_async_engine, async_sessionmaker

load_dotenv()
DATABASE_URL = os.getenv("DATABASE_URL")

engine = create_async_engine(DATABASE_URL)
async_session = async_sessionmaker(engine, expire_on_commit=False)

class Base(DeclarativeBase):
    pass

class UserStats(Base):
    __tablename__ = "user_stats"

    id: Mapped[int] = mapped_column(primary_key=True, autoincrement=True)
    user_id: Mapped[int] = mapped_column(BigInteger, unique=True)
    username: Mapped[str | None] = mapped_column(String(100))

    total_messages: Mapped[int] = mapped_column(default=0)
    voice_and_circles: Mapped[int] = mapped_column(default=0)
    stars_bought: Mapped[int] = mapped_column(default=0)
    stars_spent: Mapped[int] = mapped_column(default=0)
    app_visits: Mapped[int] = mapped_column(default=0)
    hours_spent: Mapped[int] = mapped_column(default=0)
    top_chats: Mapped[str] = mapped_column(String(500), default="[]")
    coins: Mapped[int] = mapped_column(default=0)

async def generate_fun_facts(
    total_messages: int,
    voice_and_circles: int,
    stars_bought: int,
    stars_spent: int,
    app_visits: int,
    hours_spent: int
) -> dict[str, str]:
    days = round(hours_spent / 24, 1)
    if hours_spent >= 24:
        hours_fact = f"Это целых {days} дней беспрерывного листания чатов!"
    else:
        hours_fact = "Разминка перед большими ночными переписками."

    if total_messages >= 50000:
        books = total_messages // 5000
        msg_fact = f"Ты написал текста на {books} толстых книг!"
    elif total_messages >= 10000:
        msg_fact = "Пальцы быстрее скорости звука — клавиатура скоро задымится!"
    else:
        msg_fact = "Каждое сообщение строго по делу."

    voice_minutes = round(voice_and_circles * 0.25)
    voice_fact = f"Примерно {voice_minutes} минут живого эфира — пора запускать свой подкаст!"

    if stars_spent > 0:
        stars_fact = f"Куплено {stars_bought} ⭐, потрачено {stars_spent} ⭐ — настоящий меценат Telegram!"
    else:
        stars_fact = "Звёзды бережёшь на особый случай."

    visits_fact = f"В среднем {round(app_visits / 365, 1)} открытий каждый день!"

    return {
        "messages_fact": msg_fact,
        "voice_fact": voice_fact,
        "stars_fact": stars_fact,
        "visits_fact": visits_fact,
        "hours_fact": hours_fact,
    }

async def init_db():
    async with engine.begin() as conn:
        await conn.run_sync(Base.metadata.create_all)

async def save_user_stats(
    user_id: int,
    username: str | None,
    total_messages: int,
    voice_and_circles: int,
    stars_bought: int,
    stars_spent: int,
    app_visits: int,
    hours_spent: int,
    top_chats: str = "[]"
) -> UserStats:
    coins = (total_messages // 10000) * 10 + stars_spent

    async with async_session() as session:
        user = await session.scalar(select(UserStats).where(UserStats.user_id == user_id))
        if not user:
            user = UserStats(user_id=user_id)
            session.add(user)

        user.username = username
        user.total_messages = total_messages
        user.voice_and_circles = voice_and_circles
        user.stars_bought = stars_bought
        user.stars_spent = stars_spent
        user.app_visits = app_visits
        user.hours_spent = hours_spent
        user.top_chats = top_chats
        user.coins = coins

        await session.commit()
        return user

async def get_user_rank(user_id: int) -> tuple[UserStats | None, int, int]:
    async with async_session() as session:
        user = await session.scalar(select(UserStats).where(UserStats.user_id == user_id))
        total_users = await session.scalar(select(func.count(UserStats.id))) or 0
        if not user:
            return None, 0, total_users

        higher = await session.scalar(
            select(func.count(UserStats.id)).where(UserStats.coins > user.coins)
        ) or 0
        return user, higher + 1, total_users

async def get_user_by_place(place: int) -> UserStats | None:
    if place < 1:
        return None
    async with async_session() as session:
        stmt = (
            select(UserStats)
            .order_by(UserStats.coins.desc(), UserStats.total_messages.desc())
            .offset(place - 1)
            .limit(1)
        )
        return await session.scalar(stmt)
